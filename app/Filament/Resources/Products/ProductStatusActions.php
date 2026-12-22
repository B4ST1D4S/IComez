<?php

namespace App\Filament\Resources\Products;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\Actions\ChangeProductStatus;
use App\Domain\Catalog\Actions\PublishWithSuggestedPrice;
use App\Domain\Catalog\Actions\ToggleProductSoldOut;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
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

    /**
     * «Marcar agotado» y «Quitar agotado» (D-58): el producto sigue visible en la tienda
     * con la etiqueta Agotado, sin desaparecer como al pausarlo.
     *
     * @return list<Action>
     */
    public static function soldOut(): array
    {
        return [
            Action::make('markSoldOut')
                ->label('Marcar agotado')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->visible(fn (Product $record) => $record->status === ProductStatus::Published
                    && ! app(ToggleProductSoldOut::class)->isSoldOut($record)
                    && (auth()->user()?->can('products.publish') ?? false))
                ->requiresConfirmation()
                ->modalHeading('¿Marcar como agotado?')
                ->modalDescription('Sigue viéndose en la tienda con la etiqueta «Agotado», pero nadie lo puede pedir. La sincronización del proveedor no lo vuelve a activar sola: lo quitas tú con «Quitar agotado».')
                ->modalSubmitActionLabel('Sí, marcar agotado')
                ->action(function (Product $record, Action $action): void {
                    try {
                        app(ToggleProductSoldOut::class)->markSoldOut($record, self::user());
                    } catch (CatalogRuleException $exception) {
                        self::notifyProblems($exception);
                        $action->halt();
                    }

                    Notification::make()->success()->title('Producto marcado como agotado')->body('En la tienda se ve «Agotado».')->send();
                }),
            Action::make('removeSoldOut')
                ->label('Quitar agotado')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Product $record) => app(ToggleProductSoldOut::class)->isSoldOut($record)
                    && (auth()->user()?->can('products.publish') ?? false))
                ->requiresConfirmation()
                ->modalHeading('¿Volver a ofrecerlo?')
                ->modalDescription('Se vuelve a poder pedir en la tienda. Si el proveedor lo tenía agotado, queda como disponible; si su próxima sincronización tampoco lo trae, el sistema lo volverá a agotar.')
                ->modalSubmitActionLabel('Sí, quitar agotado')
                ->action(function (Product $record, Action $action): void {
                    try {
                        app(ToggleProductSoldOut::class)->markAvailable($record, self::user());
                    } catch (CatalogRuleException $exception) {
                        self::notifyProblems($exception);
                        $action->halt();
                    }

                    Notification::make()->success()->title('Producto disponible otra vez')->send();
                }),
        ];
    }

    /** @return list<BulkAction> Agotar o reactivar varios productos de una vez. */
    public static function bulkSoldOut(): array
    {
        $run = function (Collection $records, bool $soldOut): void {
            $done = 0;
            $failed = [];

            foreach ($records as $product) {
                if (! $product instanceof Product) {
                    continue;
                }

                try {
                    $soldOut
                        ? app(ToggleProductSoldOut::class)->markSoldOut($product, self::user())
                        : app(ToggleProductSoldOut::class)->markAvailable($product, self::user());
                    $done++;
                } catch (CatalogRuleException $exception) {
                    $failed[] = "{$product->name}: ".(implode(' ', $exception->reasons) ?: $exception->getMessage());
                }
            }

            $notification = Notification::make()
                ->title($soldOut ? "{$done} producto(s) marcados como agotados" : "{$done} producto(s) disponibles otra vez")
                ->body($failed === [] ? null : 'No se pudo con '.count($failed).":\n".implode("\n", array_slice($failed, 0, 5)))
                ->status($failed === [] ? 'success' : 'warning');

            if ($failed !== []) {
                $notification->persistent();
            }

            $notification->send();
        };

        return [
            BulkAction::make('bulkMarkSoldOut')
                ->label('Marcar agotado')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Siguen visibles en la tienda con la etiqueta «Agotado», pero nadie los puede pedir.')
                ->deselectRecordsAfterCompletion()
                ->action(fn (Collection $records) => $run($records, true)),
            BulkAction::make('bulkRemoveSoldOut')
                ->label('Quitar agotado')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Se vuelven a poder pedir. Si el proveedor los tenía agotados, quedan como disponibles hasta su próxima sincronización.')
                ->deselectRecordsAfterCompletion()
                ->action(fn (Collection $records) => $run($records, false)),
        ];
    }

    private static function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new CatalogRuleException('Debes iniciar sesión.');
        }

        return $user;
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
