<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\OrderRuleException;
use App\Enums\PaymentRecordStatus;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagos del pedido. Se registran desde la cabecera del pedido y aquí se aprueban o
 * rechazan (payments.approve). El comprobante se descarga del disco privado.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Pagos';

    protected static ?string $modelLabel = 'pago';

    protected static ?string $pluralModelLabel = 'pagos';

    /** Aviso en la pestaña: pagos que falta aprobar (el mensajero solo los ve ya aprobados). */
    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $pending = $ownerRecord instanceof Order
            ? $ownerRecord->payments()->where('status', PaymentRecordStatus::PendingReview->value)->count()
            : 0;

        return $pending > 0 ? $pending.' por aprobar' : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'warning';
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['recorder', 'reviewer']))
            ->emptyStateHeading('Sin pagos registrados')
            ->emptyStateDescription('Usa «Registrar pago» cuando el cliente envíe el comprobante o pague contra entrega.')
            ->columns([
                TextColumn::make('paid_at')->label('Fecha')->dateTime('d/m/Y g:i a', 'America/Bogota'),
                TextColumn::make('method')->label('Método'),
                TextColumn::make('amount')->label('Valor')->alignEnd()->weight('semibold')->formatStateUsing(fn ($state) => Fields::cop($state)),
                TextColumn::make('reference')->label('Referencia')->placeholder('—'),
                TextColumn::make('status')->label('Estado')->badge()
                    // Efectivo que cobró el mensajero: está en sus manos hasta que lo entrega a la tienda.
                    ->formatStateUsing(fn (Payment $record) => $record->isCashHeldByCourier() ? 'Efectivo por recibir del mensajero' : $record->status->getLabel())
                    ->description(fn (Payment $record) => $record->review_note),
                TextColumn::make('recorder.name')->label('Registró')->placeholder('—'),
                TextColumn::make('reviewer.name')->label('Revisó')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('evidence')->label('Comprobante')->icon(Heroicon::OutlinedPaperClip)->color('gray')
                    ->visible(fn (Payment $record) => $record->evidence_path !== null)
                    ->action(fn (Payment $record): StreamedResponse => Storage::disk(Payment::EVIDENCE_DISK)->download((string) $record->evidence_path)),
                Action::make('approve')->label('Aprobar')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (Payment $record) => $record->status === PaymentRecordStatus::PendingReview && $this->hasPermission('payments.approve'))
                    ->requiresConfirmation()
                    ->modalDescription('Verifica que el dinero esté en la cuenta antes de aprobar.')
                    ->action(fn (Payment $record, Action $action) => $this->review($record, true, null, $action)),
                Action::make('reject')->label('Rechazar')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (Payment $record) => $record->status === PaymentRecordStatus::PendingReview && $this->hasPermission('payments.approve'))
                    ->schema([Textarea::make('note')->label('Motivo')->required()->rows(2)->maxLength(255)])
                    ->action(fn (Payment $record, array $data, Action $action) => $this->review($record, false, $data['note'], $action)),
            ]);
    }

    private function review(Payment $payment, bool $approve, ?string $note, Action $action): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            app(ReviewPayment::class)->handle($payment, $approve, $user, $note);
        } catch (OrderRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title($approve ? 'Pago aprobado' : 'Pago rechazado')->send();
        $this->redirect(ViewOrder::getUrl(['record' => $this->getOwnerRecord()]), navigate: true);
    }

    private function hasPermission(string $permission): bool
    {
        return auth()->user()?->can($permission) ?? false;
    }
}
