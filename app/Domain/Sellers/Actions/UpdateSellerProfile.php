<?php

namespace App\Domain\Sellers\Actions;

use App\Domain\Orders\CheckoutData;
use App\Enums\DocumentType;
use App\Models\User;

/**
 * Guarda los datos del vendedor (tipo y número de documento, correo, celular, celular
 * adicional y dirección). Al aprobarlo debe completarlos antes de usar su portal.
 */
class UpdateSellerProfile
{
    /**
     * @param  array{document_type: string, document_number: string, email: string, phone: string, phone_secondary?: ?string, address: string}  $data  Ya validados
     */
    public function handle(User $seller, array $data): User
    {
        $secondary = trim((string) ($data['phone_secondary'] ?? ''));

        $seller->forceFill([
            'document_type' => DocumentType::from($data['document_type']),
            'document_number' => preg_replace('/[^0-9A-Za-z]/', '', $data['document_number']),
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => CheckoutData::normalizePhone($data['phone']),
            'phone_secondary' => $secondary !== '' ? CheckoutData::normalizePhone($secondary) : null,
            'address' => trim($data['address']),
            'profile_completed_at' => $seller->profile_completed_at ?? now(),
        ])->save();

        return $seller;
    }

    public static function isComplete(User $seller): bool
    {
        return $seller->profile_completed_at !== null;
    }
}
