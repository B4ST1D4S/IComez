<?php

namespace App\Domain\Codes;

use App\Models\Supplier;
use Illuminate\Support\Str;

/**
 * Abreviatura visible del proveedor (VTC_01) para reconocerlo a simple vista en la tienda, el
 * panel y el portal del mensajero. Se arma con las iniciales del nombre (sin sufijos legales);
 * si salen menos de 3 letras, se completa con las consonantes de la última palabra. Luego un
 * número de 2 dígitos que la hace única dentro de la organización. El administrador la puede
 * cambiar en la ficha del proveedor.
 */
final class SupplierShortCode
{
    /** Formato aceptado: 2 a 6 letras o números, guion bajo y 2 dígitos (VTC_01). */
    public const PATTERN = '/^[A-Z0-9]{2,6}_\d{2}$/';

    /** Palabras que no aportan a la abreviatura. */
    private const IGNORED = ['SAS', 'S', 'A', 'SA', 'LTDA', 'LTD', 'SRL', 'EU', 'CIA', 'Y', 'DE', 'DEL', 'LA', 'LAS', 'LOS', 'EL', 'THE', 'AND', 'INC', 'CO', 'CORP'];

    /** Prefijo de letras: «Viral Tech SAS» → «VTC». */
    public static function prefix(string $name): string
    {
        $words = collect(preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($name))) ?: [])
            ->filter(fn (string $word) => $word !== '' && ! in_array($word, self::IGNORED, true))
            ->values();

        if ($words->isEmpty()) {
            return 'PRV';
        }

        $prefix = $words->take(3)->map(fn (string $word) => $word[0])->implode('');

        if (strlen($prefix) < 3) {
            // Completa con consonantes (y luego letras) de la última palabra: Tech → T, C.
            $last = (string) $words->last();
            $extra = preg_replace('/[AEIOU]/', '', substr($last, 1)).substr($last, 1);
            $prefix .= substr((string) $extra, 0, 3 - strlen($prefix));
        }

        return substr(str_pad($prefix, 3, 'X'), 0, 3);
    }

    /** Siguiente abreviatura libre en la organización: VTC_01, VTC_02… */
    public static function next(int $organizationId, string $name, ?int $ignoreSupplierId = null): string
    {
        $prefix = self::prefix($name);
        $used = Supplier::query()->withoutGlobalScopes()->withTrashed()
            ->where('organization_id', $organizationId)
            ->where('short_code', 'like', $prefix.'\_%')
            ->when($ignoreSupplierId, fn ($query, int $id) => $query->whereKeyNot($id))
            ->pluck('short_code')
            ->all();

        for ($number = 1; $number < 100; $number++) {
            $candidate = sprintf('%s_%02d', $prefix, $number);

            if (! in_array($candidate, $used, true)) {
                return $candidate;
            }
        }

        return sprintf('%s_%02d', $prefix, 99);
    }
}
