<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\Actions\PublishWithSuggestedPrice;
use App\Domain\Catalog\Actions\SyncProductPhotos;
use App\Domain\Catalog\Actions\ToggleProductSoldOut;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\ProductStatusActions;
use App\Filament\Resources\Products\Schemas\PricingSection;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    /** @var array<string, mixed>|null Valores de compra del formulario, se guardan en la oferta. */
    private ?array $pricingState = null;

    /** @var array<int|string, mixed>|null Fotos en el orden de la zona de fotos. */
    private ?array $photoPaths = null;

    public function getSubheading(): string|Htmlable|null
    {
        $product = $this->product();
        $soldOutBySupplier = $product->status === ProductStatus::Published && app(ToggleProductSoldOut::class)->isSoldOut($product);

        return $product->code.' · '.$product->status->getLabel().($soldOutBySupplier ? ' · Agotado en la tienda (el proveedor no lo tiene)' : '');
    }

    protected function getHeaderActions(): array
    {
        // Cada botón guarda antes lo que se escribió en el formulario (ganancia, costo…),
        // así nunca valida contra datos viejos.
        $statusActions = array_map(fn (Action $action) => $action->before(fn () => $this->saveBeforeAction()), ProductStatusActions::forRecord());
        $soldOutActions = array_map(fn (Action $action) => $action
            ->before(fn () => $this->saveBeforeAction())
            ->after(fn () => $this->redirect($this->getUrl(['record' => $this->product()]), navigate: true)), ProductStatusActions::soldOut());

        return [
            Action::make('publishSuggested')
                ->label('Publicar con precio sugerido')
                ->icon(Heroicon::OutlinedRocketLaunch)
                ->color('success')
                ->visible(fn () => $this->product()->status !== ProductStatus::Published && (auth()->user()?->can('products.publish') ?? false))
                ->requiresConfirmation()
                ->modalDescription('Guarda tus cambios, pone el precio sugerido a lo que no tenga precio, aprueba y publica en un solo paso.')
                ->before(fn () => $this->saveBeforeAction())
                ->action(function (Action $action): void {
                    try {
                        app(PublishWithSuggestedPrice::class)->handle($this->product(), auth()->user());
                    } catch (CatalogRuleException $exception) {
                        Notification::make()->danger()->title('No se pudo publicar')->body(implode("\n", $exception->reasons) ?: $exception->getMessage())->persistent()->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title('Producto publicado')->send();
                    $this->redirect($this->getUrl(['record' => $this->product()]), navigate: true);
                }),
            Action::make('applySuggestedPrice')
                ->label('Aplicar precio sugerido')
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->color('success')
                ->visible(fn () => auth()->user()?->can('prices.update'))
                ->requiresConfirmation()
                ->modalDescription('Guarda tus cambios y pone el precio sugerido en cada variante. Queda en el historial de precios.')
                ->before(fn () => $this->saveBeforeAction())
                ->action(function (Action $action): void {
                    try {
                        $changed = app(ApplySuggestedPrice::class)->handle($this->product(), auth()->user());
                    } catch (CatalogRuleException $exception) {
                        Notification::make()->danger()->title('No se pudo aplicar')->body(implode("\n", $exception->reasons) ?: $exception->getMessage())->persistent()->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title($changed > 0 ? 'Precio sugerido aplicado' : 'El precio ya era el sugerido')->send();
                    $this->redirect($this->getUrl(['record' => $this->product()]), navigate: true);
                }),
            ...$soldOutActions,
            ...array_slice($statusActions, 0, 3),
            ActionGroup::make([
                ...array_slice($statusActions, 3),
                DeleteAction::make()->label('Eliminar'),
            ]),
        ];
    }

    /** Carga el precio de compra de la oferta y el modo de ganancia. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['margin_mode'] = $data['margin_amount'] !== null ? 'amount' : 'percent';
        $data['photo_paths'] = $this->product()->images()->pluck('path')->all();
        $offer = PricingSection::singleVariant($this->product())?->costOffer();

        if ($offer !== null) {
            $data['pricing'] = [
                'cost' => $offer->cost,
                'cost_tax_rate' => number_format((float) $offer->cost_tax_rate, 2, '.', ''),
                'inbound_cost' => $offer->inbound_cost,
            ];
        }

        return $data;
    }

    /** Separa los datos de compra (van a la oferta) y deja un solo tipo de ganancia. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pricingState = isset($data['pricing']) && is_array($data['pricing']) ? $data['pricing'] : null;
        $this->photoPaths = isset($data['photo_paths']) && is_array($data['photo_paths']) ? $data['photo_paths'] : null;

        if (($data['margin_mode'] ?? 'percent') === 'amount') {
            $data['margin_percent'] = null;
        } else {
            $data['margin_amount'] = null;
        }

        unset($data['pricing'], $data['margin_mode'], $data['photo_paths']);

        return $data;
    }

    /** El precio de compra se guarda en la oferta; el historial lo registra la propia oferta. */
    protected function afterSave(): void
    {
        if ($this->photoPaths !== null) {
            app(SyncProductPhotos::class)->handle($this->product(), $this->photoPaths);
        }

        $offer = PricingSection::singleVariant($this->product())?->costOffer();

        if ($this->pricingState === null || $offer === null || ! auth()->user()?->can('offers.manage')) {
            return;
        }

        $offer->costChangeSource = 'manual';
        $offer->fill([
            'cost' => (int) ($this->pricingState['cost'] ?? $offer->cost),
            'cost_tax_rate' => $this->pricingState['cost_tax_rate'] ?? $offer->cost_tax_rate,
            'inbound_cost' => (int) ($this->pricingState['inbound_cost'] ?? 0),
        ])->save();
    }

    /** Guarda el formulario sin redirigir ni avisar; si algo no es válido, detiene el botón. */
    private function saveBeforeAction(): void
    {
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
        $this->getRecord()->refresh();
    }

    private function product(): Product
    {
        $record = $this->getRecord();

        if (! $record instanceof Product) {
            throw new \LogicException('Registro inesperado.');
        }

        return $record;
    }
}
