<?php

namespace App\Filament\Resources\Suppliers;

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\SupplierPrices;
use App\Models\CatalogSource;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Notifications\SupplierPriceRequest;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification as Notifier;

/**
 * «Pedir costos al proveedor»: crea un enlace secreto (7 días) para que el proveedor
 * registre costo, precio sugerido y disponibilidad, y lo envía por WhatsApp o correo.
 */
final class SupplierPriceActions
{
    public static function requestPrices(): Action
    {
        return Action::make('requestSupplierPrices')
            ->label('Pedir costos al proveedor')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('offers.manage') ?? false)
            ->modalHeading('Pedir costos al proveedor')
            ->modalDescription(fn ($record) => self::description(self::supplier($record)))
            ->modalSubmitActionLabel('Crear enlace')
            ->schema(fn ($record) => filled(app(SupplierPrices::class)->contactEmail(self::supplier($record))) ? [
                Toggle::make('send_email')->label('Enviarlo también por correo a '.app(SupplierPrices::class)->contactEmail(self::supplier($record)))->default(true),
            ] : [])
            ->action(function ($record, array $data): void {
                self::send(self::supplier($record), null, (bool) ($data['send_email'] ?? false));
            });
    }

    /**
     * «Pedir costos al proveedor» desde Productos: el enlace lleva solo los productos
     * seleccionados (filtra por proveedor y «Costo pendiente» antes de elegir).
     */
    public static function requestPricesForProducts(): BulkAction
    {
        return BulkAction::make('requestSupplierPrices')
            ->label('Pedir costos al proveedor')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('offers.manage') ?? false)
            ->modalHeading('Pedir costos al proveedor')
            ->modalDescription('El proveedor recibe un enlace de 7 días con solo los productos seleccionados: escribe su costo, precio sugerido, disponibilidad y cantidad, como en un Excel (sin cuenta). Lo que guarde te llega a «Novedades».')
            ->modalSubmitActionLabel('Crear enlace')
            ->schema(fn (Collection $records) => [
                Select::make('supplier_id')->label('Proveedor')->required()->native(false)
                    ->options($suppliers = self::suppliersOf($records))
                    ->default(count($suppliers) === 1 ? array_key_first($suppliers) : null)
                    ->helperText(fn (?string $state) => filled($state) ? self::selectionSummary($records, (int) $state) : 'Solo se envían los productos de este proveedor.')
                    ->live(),
                Toggle::make('send_email')->label('Enviarlo también por correo (si el proveedor tiene correo registrado)')->default(true),
            ])
            ->action(function (Collection $records, array $data): void {
                $supplier = Supplier::query()->findOrFail($data['supplier_id']);

                self::send($supplier, self::offerIds($records, $supplier->id), (bool) ($data['send_email'] ?? false));
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Crea el enlace, lo envía por correo si se pidió y muestra los botones para WhatsApp.
     *
     * @param  ?list<int>  $offerIds
     */
    private static function send(Supplier $supplier, ?array $offerIds, bool $sendEmail): void
    {
        $prices = app(SupplierPrices::class);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $request = $prices->requestPrices($supplier, $user, $offerIds);
            $link = $request['link'];
        } catch (CatalogSyncException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $email = $prices->contactEmail($supplier);
        $emailed = $sendEmail && $email !== null;

        if ($emailed) {
            Notifier::route('mail', $email)->notify(new SupplierPriceRequest($link));
        }

        $count = $link->offer_ids !== null ? count($link->offer_ids).' productos. ' : '';
        $until = $link->expires_at->timezone('America/Bogota')->format('d/m/Y');
        // Enlace vigente reutilizado (D-34): se dice qué se sumó y en qué prioridad.
        $title = match (true) {
            ! $request['reused'] => 'Enlace listo para '.$supplier->name,
            $request['priority'] !== null => "Se sumaron {$request['added']} productos como «Prioridad {$request['priority']}» al enlace vigente",
            default => 'Esos productos ya estaban en el enlace vigente de '.$supplier->name,
        };

        Notification::make()->success()->persistent()
            ->title($title)
            ->body($count.($request['reused'] ? "Mismo enlace, vence el {$until}. " : '').($emailed ? "Se envió por correo a {$email}. " : '')
                .'Envíalo por WhatsApp o cópialo: '.$link->publicUrl())
            ->actions([
                Action::make('whatsapp')->label('Enviar por WhatsApp')->button()->color('success')
                    ->url($prices->whatsappLink($link, $request['priority'], $request['added']), shouldOpenInNewTab: true),
                Action::make('open')->label('Abrir la hoja')->link()
                    ->url($link->publicUrl(), shouldOpenInNewTab: true),
            ])
            ->send();
    }

    /**
     * Proveedores con ofertas activas en los productos seleccionados.
     *
     * @param  Collection<int, Model>  $records
     * @return array<int, string>
     */
    private static function suppliersOf(Collection $records): array
    {
        return Supplier::query()
            ->whereHas('offers', fn (Builder $offers) => $offers->where('is_active', true)
                ->whereHas('variant', fn (Builder $variant) => $variant->whereIn('product_id', $records->modelKeys())))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Ofertas activas del proveedor en los productos seleccionados (todas sus variantes).
     *
     * @param  Collection<int, Model>  $records
     * @return list<int>
     */
    private static function offerIds(Collection $records, int $supplierId): array
    {
        return SupplierOffer::query()->where('supplier_id', $supplierId)->where('is_active', true)
            ->whereHas('variant', fn (Builder $variant) => $variant->whereIn('product_id', $records->modelKeys()))
            ->orderBy('id')->pluck('id')->all();
    }

    /** @param  Collection<int, Model>  $records */
    private static function selectionSummary(Collection $records, int $supplierId): string
    {
        $ids = self::offerIds($records, $supplierId);
        $pending = app(SupplierPrices::class)->pendingCount(Supplier::query()->findOrFail($supplierId), $ids);
        $others = $records->count() - SupplierOffer::query()->whereKey($ids)->join('product_variants', 'product_variants.id', '=', 'supplier_offers.product_variant_id')
            ->distinct()->count('product_variants.product_id');

        return count($ids).' productos de este proveedor'.($pending > 0 ? " ({$pending} sin costo)" : '').'.'
            .($others > 0 ? " Los otros {$others} seleccionados no son suyos y no se envían." : '');
    }

    private static function supplier(mixed $record): Supplier
    {
        $supplier = $record instanceof CatalogSource ? $record->supplier : $record;
        abort_unless($supplier instanceof Supplier, 404);

        return $supplier;
    }

    private static function description(Supplier $supplier): string
    {
        $pending = app(SupplierPrices::class)->pendingCount($supplier);

        return ($pending > 0 ? "{$supplier->name} tiene {$pending} productos sin costo. " : '')
            .'Se crea un enlace de 7 días donde el proveedor escribe su costo, precio sugerido, disponibilidad y cantidad, como en un Excel (sin cuenta). '
            .'Lo que guarde te llega a «Novedades» para que lo revises.';
    }
}
