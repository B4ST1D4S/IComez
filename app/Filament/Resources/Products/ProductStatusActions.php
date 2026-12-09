<?php

namespace App\Filament\Resources\Products;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\Actions\ChangeProductStatus;
use App\Domain\Catalog\Actions\PublishWithSuggestedPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Botones de cambio de estado del producto. Toda la validación vive en ChangeProductStatus;
 * aquí solo se muestran los botones aplicables y los mensajes.
 */
final class ProductStatusActions
{
    /** @var array<string, array{label: string, icon: Heroicon, color: string}> */
    private const BUTTONS = [
        'approved' => ['label' => 'Aprobar', 'icon' => Heroicon::OutlinedCheckBadge, 'color' => 'info'],
        'published' => ['label' => 'Publicar', 'icon' => Heroicon::OutlinedRocketLaunch, 'color' => 'success'],
        'paused' => ['label' => 'Pausar', 'icon' => Heroicon::OutlinedPause, 'color' => 'warning'],
        'pending_review' => ['label' => 'Enviar a revisión', 'icon' => Heroicon::OutlinedArrowUturnLeft, 'color' => 'gray'],
        'rejected' => ['label' => 'Rechazar', 'icon' => Heroicon::OutlinedXCircle, 'color' => 'danger'],
        'archived' => ['label' => 'Archivar', 'icon' => Heroicon::OutlinedArchiveBox, 'color' => 'gray'],
    ];

    /** @return list<Action> */
    public static function forRecord(): array
    {
        $actions = [];

        foreach (self::BUTTONS as $status => $button) {
            $target = ProductStatus::from($status);

            $actions[] = Action::make('status_'.$status)
                ->label($button['label'])
                ->icon($button['icon'])
                ->color($button['color'])
                ->visible(fn (Product $record) => $record->status->canTransitionTo($target))
                ->requiresConfirmation(in_array($target, [ProductStatus::Rejected, ProductStatus::Archived], true))
                ->action(function (Product $record, Action $action) use ($target): void {
                    try {
                        app(ChangeProductStatus::class)->handle($record, $target, auth()->user());
                    } catch (CatalogRuleException $exception) {
                        self::notifyProblems($exception);
                        $action->halt();
                    }

                    Notification::make()->success()->title("Producto: {$target->getLabel()}")->send();
                });
        }

        return $actions;
    }

    /** @return list<BulkAction> */
    public static function bulk(): array
    {
        $actions = [];

        foreach (['approved', 'published', 'paused', 'archived'] as $status) {
            $target = ProductStatus::from($status);
            $button = self::BUTTONS[$status];

            $actions[] = BulkAction::make('bulk_'.$status)
                ->label($button['label'])
                ->icon($button['icon'])
                ->color($button['color'])
                ->requiresConfirmation()
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records) use ($target): void {
                    $done = 0;
                    $failed = [];

                    foreach ($records as $product) {
                        if (! $product instanceof Product) {
                            continue;
                        }

                        try {
                            app(ChangeProductStatus::class)->handle($product, $target, auth()->user());
                            $done++;
                        } catch (CatalogRuleException $exception) {
                            $failed[] = "{$product->name}: {$exception->getMessage()}";
                        }
                    }

                    $notification = Notification::make()
                        ->title("{$done} producto(s): {$target->getLabel()}")
                        ->body($failed === [] ? null : 'No se pudo con '.count($failed).":\n".implode("\n", array_slice($failed, 0, 5)))
                        ->status($failed === [] ? 'success' : 'warning');

                    if ($failed !== []) {
                        $notification->persistent();
                    }

                    $notification->send();
                });
        }

        return $actions;
    }

    /** Aplica en lote el precio sugerido a los productos seleccionados (no cambia su estado). */
    public static function applySuggestedPrice(): BulkAction
    {
        return BulkAction::make('applySuggested')
            ->label('Aplicar precio sugerido')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('El precio publicado pasa al precio sugerido (costo + gastos + ganancia + IVA + redondeo). Cada cambio queda en el historial de precios.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records): void {
                $changed = 0;
                $failed = [];

                foreach ($records as $product) {
                    if (! $product instanceof Product) {
                        continue;
                    }

                    try {
                        $changed += app(ApplySuggestedPrice::class)->handle($product, auth()->user());
                    } catch (CatalogRuleException $exception) {
                        $failed[] = "{$product->name}: ".(implode(' ', $exception->reasons) ?: $exception->getMessage());
                    }
                }

                $notification = Notification::make()
                    ->title("{$changed} precio(s) actualizados")
                    ->body($failed === [] ? null : 'Sin calcular ('.count($failed)."):\n".implode("\n", array_slice($failed, 0, 5)))
                    ->status($failed === [] ? 'success' : 'warning');

                if ($failed !== []) {
                    $notification->persistent();
                }

                $notification->send();
            });
    }

    /** Publica en lote con el precio mínimo sugerido (ideal para productos importados). */
    public static function publishWithSuggestedPrice(): BulkAction
    {
        return BulkAction::make('publishSuggested')
            ->label('Publicar con precio sugerido')
            ->icon(Heroicon::OutlinedBolt)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('A las variantes sin precio les pone el precio mínimo sugerido (costo + margen + IVA + redondeo) y publica. Requiere margen definido en el producto o su categoría.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records): void {
                $done = 0;
                $failed = [];

                foreach ($records as $product) {
                    if (! $product instanceof Product) {
                        continue;
                    }

                    try {
                        app(PublishWithSuggestedPrice::class)->handle($product, auth()->user());
                        $done++;
                    } catch (CatalogRuleException $exception) {
                        $failed[] = "{$product->name}: {$exception->getMessage()}";
                    }
                }

                $notification = Notification::make()
                    ->title("{$done} producto(s) publicados")
                    ->body($failed === [] ? null : 'No se pudo con '.count($failed).":\n".implode("\n", array_slice($failed, 0, 5)))
                    ->status($failed === [] ? 'success' : 'warning');

                if ($failed !== []) {
                    $notification->persistent();
                }

                $notification->send();
            });
    }

    private static function notifyProblems(CatalogRuleException $exception): void
    {
        Notification::make()
            ->danger()
            ->title($exception->reasons === [] ? $exception->getMessage() : 'Falta completar:')
            ->body($exception->reasons === [] ? null : '• '.implode("\n• ", $exception->reasons))
            ->persistent()
            ->send();
    }
}
