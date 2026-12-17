<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\ChatOrderParser;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderRuleException;
use App\Enums\PaymentMethod;
use App\Enums\SalesChannel;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Fields;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Registrar un pedido que llegó por WhatsApp, redes o venta directa (ADR-013). Usa
 * PlaceOrder con las mismas reglas de precio, disponibilidad y reserva de la tienda.
 * Pegando el mensaje de «Terminar por WhatsApp» se llenan solos los productos.
 */
class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Registrar pedido';

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                // Izquierda: todo lo que se llena, en orden. Derecha: el resumen, que acompaña al bajar (D-50).
                Group::make([
                    Section::make('Productos')
                        ->schema([
                            Textarea::make('chat_message')->label('Pegar el mensaje de WhatsApp (opcional)')->rows(3)
                                ->placeholder('Pega aquí el mensaje que te envió el cliente desde «Terminar por WhatsApp»: los productos se llenan solos.')
                                ->live(onBlur: true)->dehydrated(false)
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    $parsed = ChatOrderParser::parse((string) $state);

                                    if ($parsed['items'] !== []) {
                                        $set('items', $parsed['items']);
                                    }

                                    if ($parsed['unknown'] !== []) {
                                        Notification::make()->warning()->title('No encontré: '.implode(', ', $parsed['unknown']))->send();
                                    }
                                }),
                            Repeater::make('items')->label('Productos')->required()->minItems(1)->defaultItems(1)
                                ->columns(['default' => 6, 'sm' => 6])->reorderable(false)->live()
                                ->addActionLabel('Agregar producto')
                                ->schema([
                                    Select::make('product_variant_id')->label('Producto')->required()->columnSpan(['default' => 4, 'sm' => 5])
                                        ->searchable()
                                        ->getSearchResultsUsing(fn (string $search) => self::variantOptions($search))
                                        ->getOptionLabelUsing(fn ($value) => self::variantLabel(ProductVariant::query()->with('product')->find($value)))
                                        ->live()
                                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                    TextInput::make('quantity')->label('Cant.')->numeric()->integer()->minValue(1)->maxValue(999)->default(1)->required()->live(onBlur: true)
                                        ->columnSpan(['default' => 2, 'sm' => 1]),
                                ]),
                        ]),

                    Section::make('Cliente')
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->schema([
                            ToggleButtons::make('channel')->label('¿Por dónde llegó?')->inline()->required()
                                ->options(collect(SalesChannel::cases())->reject(fn (SalesChannel $channel) => in_array($channel, [SalesChannel::Web, SalesChannel::Admin], true))
                                    ->mapWithKeys(fn (SalesChannel $channel) => [$channel->value => $channel->getLabel()]))
                                ->default(SalesChannel::WhatsApp->value)
                                ->columnSpan(['default' => 1, 'sm' => 2]),
                            Select::make('seller_id')->label('Vendedor (opcional)')->searchable()
                                ->options(fn () => User::role('seller')->where('organization_id', app(CurrentOrganization::class)->id())->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Si el cliente llegó por un vendedor, el pedido y su comisión quedan a su nombre.'),
                            TextInput::make('phone')->label('Celular')->tel()->required()->placeholder('300 123 4567')
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (?string $state, Set $set, Get $get) => self::fillKnownCustomer($state, $set, $get))
                                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                    if (CheckoutData::normalizePhone((string) $value) === null) {
                                        $fail('Escribe un celular colombiano válido de 10 dígitos.');
                                    }
                                })
                                ->helperText('Si ya compró, se llenan sus datos.'),
                            TextInput::make('name')->label('Nombre')->required()->minLength(3)->maxLength(120),
                            TextInput::make('email')->label('Correo')->email()->maxLength(160),
                        ]),

                    Section::make('Entrega y pago')
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->schema([
                            Select::make('shipping_zone_id')->label('Zona de entrega')->required()->live()
                                ->options(fn () => ShippingZone::query()->orderBy('sort_order')->orderBy('name')->get()
                                    ->mapWithKeys(fn (ShippingZone $zone) => [$zone->id => $zone->name.' · '.Fields::cop($zone->fee).($zone->is_active ? '' : ' (inactiva en la tienda)')])),
                            Fields::money('shipping_fee_override', 'Envío acordado (opcional)')->live(onBlur: true)
                                ->helperText('Vacío = tarifa de la zona.'),
                            Select::make('payment_method')->label('Pago')->required()->native(false)
                                ->options([
                                    PaymentMethod::BankTransfer->value => PaymentMethod::BankTransfer->getLabel(),
                                    PaymentMethod::CashOnDelivery->value => PaymentMethod::CashOnDelivery->getLabel(),
                                    PaymentMethod::Cash->value => PaymentMethod::Cash->getLabel(),
                                ])
                                ->default(PaymentMethod::BankTransfer->value),
                            TextInput::make('address')->label('Dirección')->required()->minLength(5)->maxLength(200)->columnSpan(['default' => 1, 'sm' => 2]),
                            TextInput::make('neighborhood')->label('Barrio')->maxLength(100),
                            TextInput::make('address_details')->label('Apto, torre o referencia')->maxLength(150),
                            Textarea::make('notes')->label('Notas del cliente')->rows(1)->maxLength(500)->columnSpan(['default' => 1, 'sm' => 2]),
                            Checkbox::make('accepts_policy')->label('El cliente autorizó el tratamiento de sus datos para este pedido (Ley 1581)')
                                ->accepted()->columnSpanFull()
                                ->validationMessages(['accepted' => 'Confirma la autorización de datos del cliente.']),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 2]),

                Group::make([
                    Section::make('Resumen')
                        ->schema([
                            Html::make(fn (Get $get) => self::summary($get)),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 1])->extraAttributes(['class' => 'ic-follow']),
            ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $items = [];

        foreach ($data['items'] ?? [] as $item) {
            $variantId = (int) ($item['product_variant_id'] ?? 0);
            $items[$variantId] = ($items[$variantId] ?? 0) + (int) ($item['quantity'] ?? 0);
        }

        try {
            return app(PlaceOrder::class)->handle($items, new CheckoutData(
                name: trim((string) $data['name']),
                phone: (string) CheckoutData::normalizePhone((string) $data['phone']),
                email: filled($data['email'] ?? null) ? mb_strtolower(trim((string) $data['email'])) : null,
                shippingZoneId: (int) $data['shipping_zone_id'],
                address: trim((string) $data['address']),
                neighborhood: filled($data['neighborhood'] ?? null) ? trim((string) $data['neighborhood']) : null,
                addressDetails: filled($data['address_details'] ?? null) ? trim((string) $data['address_details']) : null,
                notes: filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                paymentMethod: PaymentMethod::from((string) $data['payment_method']),
                acceptsDataPolicy: (bool) ($data['accepts_policy'] ?? false),
                channel: SalesChannel::from((string) $data['channel']),
                recordedById: auth()->id(),
                shippingFeeOverride: $data['shipping_fee_override'] ?? null,
                sellerId: filled($data['seller_id'] ?? null) ? (int) $data['seller_id'] : null,
            ));
        } catch (OrderRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    protected function getRedirectUrl(): string
    {
        return OrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        /** @var Order $order */
        $order = $this->getRecord();

        return "Pedido {$order->code} registrado. Confírmalo cuando verifiques la disponibilidad.";
    }

    /** @return array<int, string> */
    private static function variantOptions(string $search): array
    {
        $term = '%'.mb_strtolower(trim($search)).'%';

        return ProductVariant::query()
            ->where('is_active', true)
            ->whereNotNull('price')
            ->whereHas('product', fn (Builder $query) => $query->visibleInStore())
            ->where(fn (Builder $query) => $query
                ->whereRaw('lower(sku) like ?', [$term])
                ->orWhereHas('product', fn (Builder $product) => $product
                    ->whereRaw('lower(name) like ?', [$term])
                    ->orWhereRaw('lower(code) like ?', [$term])))
            ->with('product')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant) => [$variant->id => self::variantLabel($variant)])
            ->all();
    }

    private static function variantLabel(?ProductVariant $variant): ?string
    {
        return $variant === null ? null : $variant->displayName().' · '.$variant->product->code.' · '.Fields::cop($variant->price);
    }

    /** Si el celular ya es cliente, llena nombre, correo y la última dirección usada. */
    private static function fillKnownCustomer(?string $phone, Set $set, Get $get): void
    {
        $normalized = CheckoutData::normalizePhone((string) $phone);
        $customer = $normalized !== null ? Customer::query()->where('phone', $normalized)->first() : null;

        if ($customer === null) {
            return;
        }

        $set('name', $get('name') ?: $customer->name);
        $set('email', $get('email') ?: $customer->email);
        $lastOrder = Order::query()->where('customer_id', $customer->id)->latest('placed_at')->first();

        if ($lastOrder !== null && blank($get('address'))) {
            $set('address', $lastOrder->address);
            $set('neighborhood', $lastOrder->neighborhood);
            $set('address_details', $lastOrder->address_details);
            $set('shipping_zone_id', $lastOrder->shipping_zone_id);
        }
    }

    /** Subtotal, envío y total en vivo mientras se arma el pedido. */
    private static function summary(Get $get): HtmlString
    {
        $items = collect($get('items') ?? [])->filter(fn ($item) => filled($item['product_variant_id'] ?? null));
        $variants = ProductVariant::query()->whereKey($items->pluck('product_variant_id')->all())->get()->keyBy('id');
        $subtotal = $items->sum(fn ($item) => (int) ($variants->get((int) $item['product_variant_id'])->price ?? 0) * max(0, (int) ($item['quantity'] ?? 0)));
        $zone = filled($get('shipping_zone_id')) ? ShippingZone::query()->find($get('shipping_zone_id')) : null;
        $override = $get('shipping_fee_override');
        $shipping = filled($override) ? (int) preg_replace('/\D+/', '', (string) $override) : $zone?->feeFor($subtotal);

        $row = fn (string $label, string $value, bool $strong = false) => '<div style="display:flex;justify-content:space-between;padding:.35rem 0;'.($strong ? 'font-weight:700;font-size:1.15rem;border-top:1px solid rgba(127,127,127,.25);margin-top:.35rem;padding-top:.6rem' : '').'"><span>'.e($label).'</span><span>'.e($value).'</span></div>';

        return new HtmlString(
            $row('Productos ('.$items->sum(fn ($item) => (int) ($item['quantity'] ?? 0)).')', Fields::cop($subtotal))
            .$row('Envío', $shipping === null ? 'Elige la zona' : ($shipping === 0 ? 'Gratis' : Fields::cop($shipping)))
            .$row('Total', Fields::cop($subtotal + ($shipping ?? 0)), true)
            .'<p style="margin-top:.6rem;font-size:.8rem;opacity:.7">Queda pendiente: confírmalo cuando verifiques disponibilidad con el proveedor.</p>'
        );
    }
}
