<?php

namespace App\Livewire\Panel;

use App\Enums\StorePalette;
use App\Models\User;
use App\Support\StoreAppearance;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Paleta de colores en el menú de usuario del panel (ADR-015). Guarda en la cuenta la misma
 * elección del botón de apariencia de la tienda y recarga la página para pintar los colores.
 */
class PalettePicker extends Component
{
    public function choose(string $palette): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            app(StoreAppearance::class)->save($user, $palette, null);
        } catch (HttpException) {
            Notification::make()->danger()->title('Esa paleta no está disponible para tu cuenta.')->send();

            return;
        }

        $this->js('window.location.reload()');
    }

    public function render(): View
    {
        $appearance = app(StoreAppearance::class);
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;

        return view('livewire.panel.palette-picker', [
            /** @var list<StorePalette> */
            'palettes' => $user !== null && $appearance->canChoose($user) ? $appearance->palettesFor($user) : [],
            'current' => $appearance->paletteFor($user),
        ]);
    }
}
