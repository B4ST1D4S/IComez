<?php

namespace App\Filament\Resources\StoreSections\Pages;

use App\Domain\Storefront\Actions\SetSeasonCategory;
use App\Domain\Storefront\Actions\UpdateBrandLogo;
use App\Domain\Storefront\StorefrontRuleException;
use App\Domain\Storefront\StoreThemes;
use App\Enums\ChristmasPalette;
use App\Enums\StorePalette;
use App\Enums\StoreTheme;
use App\Filament\Resources\StoreSections\StoreSectionResource;
use App\Models\Category;
use App\Models\Organization;
use App\Models\StoreSection;
use App\Models\StoreThemeVersion;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use App\Support\SocialSettings;
use App\Support\StoreAppearance;
use App\Support\Storefront;
use App\Support\StoreSections;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Diseño de la tienda: estilo (ADR-019), paleta de colores (ADR-015), botones sociales
 * (ADR-020) y secciones del inicio, en una sola página. Solo cambian la presentación.
 */
class ManageStoreSections extends ManageRecords
{
    protected static string $resource = StoreSectionResource::class;

    protected static ?string $title = 'Diseño de la tienda';

    protected ?string $subheading = 'Todo lo que define cómo se ve la tienda en un solo lugar: estilo, paleta de colores, botones sociales y las secciones del inicio (arrástralas para ordenarlas, actívalas o prográmalas por fechas).';

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.store-themes')
                ->visible(fn () => $this->user()->can('themes.view'))
                ->viewData(fn () => $this->themesData()),
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('suggested')
                ->label('Cargar inicio sugerido')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->visible(fn () => ! StoreSection::query()->exists())
                ->requiresConfirmation()
                ->modalDescription('Crea portada, beneficios, promociones, tendencia, categorías y recién llegados para que los edites.')
                ->action(function (): void {
                    foreach (StoreSections::suggested() as $attributes) {
                        StoreSection::query()->create($attributes);
                    }

                    Notification::make()->success()->title('Inicio sugerido cargado')->send();
                }),
            Action::make('season')
                ->label(fn () => 'Temporada'.(($season = app(Storefront::class)->seasonCategory()) !== null ? ': '.$season->name : ''))
                ->icon(Heroicon::OutlinedGift)
                ->color('gray')
                ->visible(fn () => $this->user()->can('themes.customize'))
                ->modalHeading('Categoría de temporada')
                ->modalDescription('En «Todo» los productos salen mezclados al azar entre categorías (cambia cada día). Los de la categoría de temporada salen más al principio, intercalados con los demás. Además queda primera en la fila de categorías. La página de inicio no cambia.')
                ->fillForm(fn (): array => ['season_category_id' => $this->organization()->season_category_id])
                ->schema([
                    Select::make('season_category_id')->label('Categoría de temporada')->placeholder('Ninguna (mezcla sin preferencia)')
                        ->options(fn () => Category::query()->active()->roots()->orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                ])
                ->action(function (array $data): void {
                    abort_unless($this->user()->can('themes.customize'), 403);

                    $category = filled($data['season_category_id'] ?? null) ? Category::query()->active()->find($data['season_category_id']) : null;
                    app(SetSeasonCategory::class)->handle($this->organization(), $category);

                    Notification::make()->success()->title($category !== null ? "Temporada: {$category->name}" : 'Sin categoría de temporada')->send();
                }),
            Action::make('preview')->label('Ver la tienda')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(route('store.home'), shouldOpenInNewTab: true),
            CreateAction::make()->label('Nueva sección'),
        ];
    }

    /** Guarda un tema como borrador: la tienda no cambia hasta publicarlo. */
    public function saveThemeDraftAction(): Action
    {
        return Action::make('saveThemeDraft')
            ->label('Elegir como borrador')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->user()->can('themes.select'))
            ->action(fn (array $arguments) => $this->attempt(
                fn (StoreThemes $themes) => $themes->saveDraft($this->organization(), $this->themeFrom($arguments), $this->user()),
                'Borrador guardado: revísalo con «Vista previa» y publícalo cuando quieras.',
            ));
    }

    /** Publica un tema directamente (con confirmación). */
    public function publishThemeAction(): Action
    {
        return Action::make('publishTheme')
            ->label('Publicar')
            ->icon(Heroicon::OutlinedRocketLaunch)
            ->size('sm')
            ->visible(fn () => $this->user()->can('themes.publish'))
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => '¿Publicar «'.$this->themeFrom($arguments)->getLabel().'»?')
            ->modalDescription('Todos los clientes verán la tienda con este estilo. Productos, precios, pedidos y pagos no cambian. Puedes volver atrás desde el historial.')
            ->modalSubmitActionLabel('Sí, publicar')
            ->action(fn (array $arguments) => $this->attempt(
                fn (StoreThemes $themes) => $themes->publishTheme($this->organization(), $this->themeFrom($arguments), $this->user()),
                'Tema publicado en la tienda.',
            ));
    }

    public function publishDraftAction(): Action
    {
        return Action::make('publishDraft')
            ->label('Publicar borrador')
            ->icon(Heroicon::OutlinedRocketLaunch)
            ->visible(fn () => $this->user()->can('themes.publish'))
            ->requiresConfirmation()
            ->modalHeading('¿Publicar el borrador?')
            ->modalDescription('Todos los clientes verán la tienda con el tema del borrador. Puedes volver atrás desde el historial.')
            ->modalSubmitActionLabel('Sí, publicar')
            ->action(fn () => $this->attempt(
                fn (StoreThemes $themes) => $themes->publishDraft($this->organization(), $this->user()),
                'Borrador publicado en la tienda.',
            ));
    }

    public function discardDraftAction(): Action
    {
        return Action::make('discardDraft')
            ->label('Descartar')
            ->color('gray')
            ->visible(fn () => $this->user()->can('themes.select'))
            ->requiresConfirmation()
            ->modalHeading('¿Descartar el borrador?')
            ->action(fn () => $this->attempt(
                fn (StoreThemes $themes) => $themes->discardDraft($this->organization(), $this->user()),
                'Borrador descartado.',
            ));
    }

    public function restoreOriginalAction(): Action
    {
        return Action::make('restoreOriginal')
            ->label('Restaurar original')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->user()->can('themes.restore'))
            ->requiresConfirmation()
            ->modalHeading('¿Volver al diseño original de IComez?')
            ->modalDescription('La tienda vuelve a verse como siempre (Tema 01). Queda en el historial.')
            ->modalSubmitActionLabel('Sí, restaurar')
            ->action(fn () => $this->attempt(
                fn (StoreThemes $themes) => $themes->restoreOriginal($this->organization(), $this->user()),
                'La tienda volvió al diseño original.',
            ));
    }

    public function restoreVersionAction(): Action
    {
        return Action::make('restoreVersion')
            ->label('Volver a esta versión')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->size('xs')
            ->link()
            ->visible(fn () => $this->user()->can('themes.restore'))
            ->requiresConfirmation()
            ->modalHeading('¿Volver a esta versión?')
            ->modalDescription('Se publica de nuevo ese tema. La versión actual queda en el historial.')
            ->modalSubmitActionLabel('Sí, volver')
            ->action(function (array $arguments): void {
                $version = StoreThemeVersion::query()->find((int) ($arguments['version'] ?? 0));

                if (! $version instanceof StoreThemeVersion) {
                    Notification::make()->danger()->title('Esa versión ya no existe.')->send();

                    return;
                }

                $this->attempt(
                    fn (StoreThemes $themes) => $themes->restore($this->organization(), $version, $this->user()),
                    'Versión restaurada en la tienda.',
                );
            });
    }

    /**
     * Botones sociales y «Descubre» (ADR-020): qué botones salen y en qué estilos.
     * Los comentarios quedan para la fase 2.
     */
    public function socialSettingsAction(): Action
    {
        return Action::make('socialSettings')
            ->label('Botones sociales y Descubre')
            ->icon(Heroicon::OutlinedHeart)
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->user()->can('themes.customize'))
            ->modalHeading('Botones sociales y «Descubre»')
            ->modalDescription('«Me gusta», «Guardar» y «Compartir» funcionan con o sin cuenta. Los comentarios llegarán en una segunda fase.')
            ->fillForm(function (): array {
                $settings = app(SocialSettings::class)->all($this->organization());

                return [
                    'feed' => $settings['feed'],
                    'buttons' => array_keys(array_filter($settings['buttons'])),
                    'themes' => $settings['themes'],
                    'slide_seconds' => (string) $settings['slide_seconds'],
                ];
            })
            ->schema([
                Toggle::make('feed')->label('Mostrar «Descubre» (catálogo en formato de feed vertical)'),
                CheckboxList::make('buttons')->label('Botones')->options(SocialSettings::BUTTONS)->columns(3),
                CheckboxList::make('themes')->label('Estilos donde salen en las tarjetas y la ficha')
                    ->options(collect(StoreTheme::cases())->mapWithKeys(fn (StoreTheme $theme) => [$theme->value => $theme->getLabel()]))
                    ->columns(2)
                    ->helperText('En «Descubre» y en el estilo «Vitrina Social» salen siempre los botones encendidos.'),
                Select::make('slide_seconds')->label('Segundos por foto (fotos que pasan solas)')
                    ->options(collect(SocialSettings::SLIDE_SECONDS_OPTIONS)->mapWithKeys(fn (float $seconds) => [(string) $seconds => str_replace('.', ',', (string) $seconds).' s']))
                    ->selectablePlaceholder(false)
                    ->helperText('Vitrina Social y «Descubre». Los videos de producto duran lo que dure el video.'),
            ])
            ->action(function (array $data): void {
                abort_unless($this->user()->can('themes.customize'), 403);

                $this->organization()->forceFill(['social_settings' => SocialSettings::normalize($data)])->save();
                Notification::make()->success()->title('Botones sociales guardados')->send();
            });
    }

    /**
     * Paleta de colores de la tienda (ADR-015), dentro del mismo módulo que el estilo: la paleta
     * que ven todos y las que puede elegir el cliente registrado desde el botón de la luna.
     */
    public function paletteSettingsAction(): Action
    {
        return Action::make('paletteSettings')
            ->label(fn (): string => 'Paleta: '.$this->organization()->store_palette->getLabel())
            ->icon(Heroicon::OutlinedSwatch)
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->user()->can('storefront.manage'))
            ->modalHeading('Paleta de colores')
            ->modalDescription('Cada paleta tiene su versión clara y su versión oscura. El cliente cambia entre claro y oscuro con el botón de la luna. Se combina con cualquier estilo.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Guardar paleta')
            ->fillForm(fn (): array => [
                'store_palette' => $this->organization()->store_palette->value,
                'allowed_palettes' => $this->organization()->allowed_palettes ?? [],
            ])
            ->schema(function (): array {
                $options = collect(StorePalette::cases())->mapWithKeys(fn (StorePalette $palette) => [$palette->value => $palette->getLabel()]);
                $descriptions = collect(StorePalette::cases())->mapWithKeys(fn (StorePalette $palette) => [$palette->value => $palette->getDescription()]);

                return [
                    Html::make(fn () => self::palettePreview()),
                    Radio::make('store_palette')->label('Paleta de la tienda (la ven todos los visitantes)')->required()->options($options)->descriptions($descriptions)->columns(2),
                    CheckboxList::make('allowed_palettes')->label('Paletas que un cliente con cuenta puede elegir')
                        ->helperText('Desde el botón de la luna. Si no marcas ninguna, todos ven la paleta de la tienda.')
                        ->options($options)->columns(3)->bulkToggleable(),
                ];
            })
            ->action(function (array $data): void {
                abort_unless($this->user()->can('storefront.manage'), 403);

                // Se guarda sobre la organización activa (la misma que usa la tienda en esta petición).
                app(StoreAppearance::class)->saveOrganizationPalettes(
                    app(CurrentOrganization::class)->getOrFail(),
                    StorePalette::from((string) $data['store_palette']),
                    (array) ($data['allowed_palettes'] ?? []),
                );
                Notification::make()->success()->title('Paleta guardada')->body('Recarga la tienda para verla.')->send();
            });
    }

    /**
     * Logo de la empresa (D-69): sube su propio ícono (p. ej. con gorro de Navidad) y cambia
     * en todos lados: tienda, portales, panel y pestaña del navegador. Un clic vuelve al original.
     */
    public function brandLogoAction(): Action
    {
        return Action::make('brandLogo')
            ->label(fn (): string => filled($this->organization()->logo_path) ? 'Logo: personalizado' : 'Logo')
            ->icon(Heroicon::OutlinedPhoto)
            ->color(fn (): string => filled($this->organization()->logo_path) ? 'primary' : 'gray')
            ->size('sm')
            ->tooltip('Cambia el ícono de la marca en la tienda, los portales, el panel y la pestaña del navegador.')
            ->visible(fn () => $this->user()->can('themes.customize'))
            ->modalHeading('Logo de la empresa')
            ->modalDescription('Sube el ícono cuadrado (PNG con fondo transparente se ve mejor). El nombre «IComez» sigue al lado. Cambia en todos lados al guardar.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Guardar logo')
            ->fillForm(fn (): array => ['logo_path' => $this->organization()->logo_path])
            ->schema([
                FileUpload::make('logo_path')->label('Ícono')->image()->required()
                    ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('brand')
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048)
                    ->imageEditor()->imageEditorAspectRatioOptions(['1:1', null])
                    ->helperText('Máximo 2 MB. Puedes recortarlo con el lápiz después de subirlo.'),
            ])
            ->extraModalFooterActions(fn (): array => filled($this->organization()->logo_path) ? [
                Action::make('restoreLogo')->label('Volver al logo original')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->requiresConfirmation()->modalDescription('Se quita el logo personalizado y vuelve el de IComez.')
                    ->cancelParentActions()
                    ->action(fn () => $this->saveLogo(null)),
            ] : [])
            ->action(fn (array $data) => $this->saveLogo($data['logo_path'] ?? null));
    }

    private function saveLogo(?string $path): void
    {
        try {
            app(UpdateBrandLogo::class)->handle(app(CurrentOrganization::class)->getOrFail(), $path, $this->user());
        } catch (StorefrontRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()
            ->title($path === null ? 'Volvió el logo original' : 'Logo actualizado')
            ->body('Ya se ve en la tienda, los portales y el panel. Recarga para verlo.')->send();
    }

    /**
     * Franja superior de la tienda (domicilio y «Vende con nosotros», D-51): un clic la
     * muestra u oculta en todos los estilos. Se guarda al instante.
     */
    public function promoBarAction(): Action
    {
        return Action::make('promoBar')
            ->label(fn (): string => $this->organization()->show_promo_bar ? 'Franja superior: visible' : 'Franja superior: oculta')
            ->icon(fn (): Heroicon => $this->organization()->show_promo_bar ? Heroicon::OutlinedEye : Heroicon::OutlinedEyeSlash)
            ->color(fn (): string => $this->organization()->show_promo_bar ? 'gray' : 'warning')
            ->size('sm')
            ->tooltip('La franja de colores de arriba de la tienda: domicilio y «Vende con nosotros». Un clic la muestra u oculta.')
            ->visible(fn () => $this->user()->can('themes.customize'))
            ->action(function (): void {
                abort_unless($this->user()->can('themes.customize'), 403);

                $organization = app(CurrentOrganization::class)->getOrFail();
                $organization->forceFill(['show_promo_bar' => ! $organization->show_promo_bar])->save();
                Notification::make()->success()
                    ->title($organization->show_promo_bar ? 'Franja superior visible' : 'Franja superior oculta')
                    ->body('Recarga la tienda para verlo.')->send();
            });
    }

    /**
     * Colores del estilo «Navidad» (D-48): borgoña, rojo, verde pino o noche, siempre con oro.
     * Se guarda al instante; si Navidad está publicado, la tienda cambia al recargar.
     */
    public function christmasColorsAction(): Action
    {
        return Action::make('christmasColors')
            ->label(fn (): string => 'Colores: '.$this->organization()->christmas_palette->getLabel())
            ->icon(Heroicon::OutlinedSwatch)
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->user()->can('themes.customize'))
            ->modalHeading('Colores de Navidad')
            ->modalDescription('Todas llevan oro con brillo y nieve. Cambia el fondo y la cinta.')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Guardar colores')
            ->fillForm(fn (): array => ['christmas_palette' => $this->organization()->christmas_palette->value])
            ->schema([
                Html::make(fn () => self::christmasPreview()),
                Radio::make('christmas_palette')->label('Combinación')->required()->columns(2)
                    ->options(collect(ChristmasPalette::cases())->mapWithKeys(fn (ChristmasPalette $palette) => [$palette->value => $palette->getLabel()]))
                    ->descriptions(collect(ChristmasPalette::cases())->mapWithKeys(fn (ChristmasPalette $palette) => [$palette->value => $palette->getDescription()])),
            ])
            ->action(function (array $data): void {
                abort_unless($this->user()->can('themes.customize'), 403);

                app(CurrentOrganization::class)->getOrFail()->forceFill(['christmas_palette' => ChristmasPalette::from((string) $data['christmas_palette'])])->save();
                Notification::make()->success()->title('Colores de Navidad guardados')->body('Recarga la tienda o la vista previa para verlos.')->send();
            });
    }

    /** Muestra de cada combinación navideña: fondo, oro y cinta. */
    private static function christmasPreview(): HtmlString
    {
        $cards = collect(ChristmasPalette::cases())->map(function (ChristmasPalette $palette): string {
            $c = $palette->swatches();

            return '<div style="border-radius:16px;overflow:hidden;border:1px solid '.$c['gold'].'55;background:radial-gradient(circle at 50% 35%,'.$c['mid'].','.$c['deep'].' 80%);padding:14px 12px;text-align:center">'
                .'<div style="color:'.$c['gold'].';font-size:22px;line-height:1">❄</div>'
                .'<div style="color:'.$c['gold'].';font-family:\'Great Vibes\',cursive;font-size:24px;margin:4px 0">Feliz Navidad</div>'
                .'<div style="color:#fff;font-size:12px;font-weight:600">'.e($palette->getLabel()).'</div>'
                .'<div style="display:flex;justify-content:center;gap:4px;margin-top:8px"><i style="width:14px;height:14px;border-radius:99px;background:'.$c['gold'].'"></i><i style="width:14px;height:14px;border-radius:99px;background:'.$c['ribbon'].'"></i></div>'
                .'</div>';
        })->implode('');

        return new HtmlString('<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(150px,1fr))">'.$cards.'</div>');
    }

    /** Muestra de cada paleta en claro y en oscuro: rótulo, nombre y botón principal. */
    private static function palettePreview(): HtmlString
    {
        $cards = collect(StorePalette::cases())->map(function (StorePalette $palette): string {
            $light = $palette->swatches();
            $dark = $palette->darkSwatches();

            return '<div style="border:1px solid rgb(127 127 127 / .25);border-radius:16px;overflow:hidden;min-width:0">'
                .'<div style="background:'.$light['background'].';padding:12px">'
                .'<div style="color:'.$light['accent'].';font-size:10px;font-weight:600;letter-spacing:.18em;text-transform:uppercase">— Claro</div>'
                .'<div style="color:'.$light['text'].';font-weight:600;font-size:14px;margin:6px 0 8px">'.e($palette->getLabel()).'</div>'
                .'<span style="display:inline-block;background:'.$light['button'].';color:'.$palette->buttonText().';border-radius:999px;padding:5px 11px;font-size:12px;font-weight:600">Lo quiero</span>'
                .'</div>'
                .'<div style="background:'.$dark['background'].';padding:8px 12px;display:flex;align-items:center;justify-content:space-between">'
                .'<span style="color:'.$dark['accent'].';font-size:10px;font-weight:600;letter-spacing:.18em;text-transform:uppercase">— Oscuro</span>'
                .'<span style="width:14px;height:14px;border-radius:999px;background:'.$dark['accent'].'"></span>'
                .'</div></div>';
        })->implode('');

        return new HtmlString('<div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(150px,1fr))">'.$cards.'</div>');
    }

    /** @return array<string, mixed> */
    private function themesData(): array
    {
        $themes = app(StoreThemes::class);
        $organization = $this->organization();
        $user = $this->user();

        return [
            'themes' => StoreTheme::cases(),
            'published' => $themes->published($organization),
            'draft' => $themes->draft($organization)?->loadMissing('creator'),
            'lastChanges' => collect(StoreTheme::cases())->mapWithKeys(fn (StoreTheme $theme) => [$theme->value => $themes->lastChangeOf($organization, $theme)]),
            'history' => $themes->history($organization, 15),
            'canPreview' => $user->can('themes.preview'),
        ];
    }

    /** Ejecuta una acción de temas y traduce sus errores a una notificación. */
    private function attempt(Closure $callback, string $success): void
    {
        try {
            $callback(app(StoreThemes::class));
        } catch (StorefrontRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }

    /** @param  array<string, mixed>  $arguments */
    private function themeFrom(array $arguments): StoreTheme
    {
        $theme = StoreTheme::tryFrom((string) ($arguments['theme'] ?? ''));

        abort_if($theme === null, 404);

        return $theme;
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail(app(CurrentOrganization::class)->id());
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
