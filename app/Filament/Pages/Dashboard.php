<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\Period;
use App\Domain\Analytics\SalesAnalytics;
use App\Support\Spreadsheet;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inicio del panel con las estadísticas (ADR-017): Radar con lo que necesita atención,
 * ventas, visitas, clientes, productos más vendidos, vendedores y canales, con un solo
 * selector de periodo para todo.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Inicio';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    public function getSubheading(): ?string
    {
        return 'Todo se calcula solo con los pedidos, visitas y vendedores. Ventas concretadas = pedidos completados (entregados y pagados).';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label('Periodo')->options(Period::OPTIONS)->default('30d')->selectablePlaceholder(false)->native(false),
        ])->columns(['md' => 3, 'xl' => 4]);
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 6];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Exportar informe')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn () => auth()->user()?->can('reports.view') ?? false)
                ->action(fn () => $this->exportReport()),
        ];
    }

    /** La tarjeta «Visitas a la tienda» abre este detalle sin salir del inicio. */
    #[On('open-visits-detail')]
    public function openVisitsDetail(): void
    {
        $this->mountAction('visitsDetail');
    }

    /** Detalle de visitas del periodo: vendedores, orígenes, dispositivos y páginas de entrada. */
    public function visitsDetailAction(): Action
    {
        return Action::make('visitsDetail')
            ->label('Detalle de visitas')
            ->authorize(fn () => auth()->user()?->can('reports.view') ?? false)
            ->modalHeading(fn () => 'Visitas a la tienda · '.Period::fromKey($this->filters['period'] ?? null)->label)
            ->modalDescription('Cada entrada cuenta como una visita: si alguien vuelve después de 30 minutos, suma otra.')
            ->modalIcon(Heroicon::OutlinedEye)
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->modalContent(fn () => view('filament.pages.visits-detail', [
                'detail' => app(SalesAnalytics::class)->visitBreakdown(Period::fromKey($this->filters['period'] ?? null)),
            ]));
    }

    /** Informe del periodo en Excel: ventas por día, productos más vendidos y vendedores. */
    private function exportReport(): StreamedResponse
    {
        abort_unless(auth()->user()?->can('reports.view') ?? false, 403);

        $period = Period::fromKey($this->filters['period'] ?? null);
        $analytics = app(SalesAnalytics::class);
        $daily = $analytics->daily($period);
        $canSeeCosts = auth()->user()->can('offers.view_costs');

        $rows = (function () use ($analytics, $period, $daily, $canSeeCosts) {
            foreach ($daily['dates'] as $index => $date) {
                yield [$date, $daily['revenue'][$index], $daily['orders'][$index], $daily['visits'][$index], $daily['visitors'][$index]];
            }

            yield [];
            yield ['Producto', 'Código', 'Unidades', 'Ventas', 'Pedidos', 'Visitas', $canSeeCosts ? 'Utilidad bruta' : null];

            foreach ($analytics->topProducts($period, 100) as $product) {
                yield [$product['name'], $product['code'], $product['units'], $product['revenue'], $product['orders'], $product['visitors'], $canSeeCosts ? $product['profit'] : null];
            }

            yield [];
            yield ['Vendedor', 'Código', 'Visitas', 'Pedidos', 'Ventas concretadas', 'Pedidos completados', 'Comisión por pagar'];

            foreach ($analytics->sellerRanking($period) as $seller) {
                yield [$seller['name'], $seller['code'], $seller['visitors'], $seller['orders'], $seller['revenue'], $seller['completed'], $seller['commission_due']];
            }
        })();

        return Spreadsheet::download('informe-'.str($period->label)->slug(), ['Fecha', 'Ventas concretadas', 'Pedidos recibidos', 'Visitas', 'Visitantes'], $rows);
    }
}
