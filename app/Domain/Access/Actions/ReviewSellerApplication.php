<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\AccessRuleException;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\SellerApplicationStatus;
use App\Models\SellerApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba o rechaza una solicitud de vendedor. Aprobar crea el usuario «seller» y devuelve
 * la contraseña generada para entregársela (se muestra una sola vez).
 */
class ReviewSellerApplication
{
    public function __construct(private CreateUserAccount $createUser, private SellerReferrals $referrals) {}

    /**
     * @return ?string Contraseña generada si se aprobó.
     */
    public function handle(SellerApplication $application, bool $approve, User $by, ?string $note = null): ?string
    {
        if (! $by->can('users.manage')) {
            throw new AccessRuleException('No tienes permiso para revisar solicitudes.');
        }

        if ($application->status !== SellerApplicationStatus::Pending) {
            throw new AccessRuleException('Esta solicitud ya fue revisada.');
        }

        if (! $approve && blank($note)) {
            throw new AccessRuleException('Indica el motivo del rechazo.');
        }

        return DB::transaction(function () use ($application, $approve, $by, $note): ?string {
            $password = null;
            $userId = null;

            if ($approve) {
                $created = $this->createUser->handle($application->name, $application->email, $application->phone, 'seller', $by);
                $password = $created['password'];
                $userId = $created['user']->id;
                // Su enlace queda listo desde el primer día (ADR-017).
                $this->referrals->ensureCode($created['user']);
            }

            $application->forceFill([
                'status' => $approve ? SellerApplicationStatus::Approved : SellerApplicationStatus::Rejected,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'review_note' => $note,
                'user_id' => $userId,
            ])->save();

            return $password;
        });
    }
}
