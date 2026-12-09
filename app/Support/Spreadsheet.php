<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta e importa hojas de Excel (.xlsx) o CSV. Las exportaciones salen con encabezado
 * en negrilla y columnas anchas, listas para editar y volver a subir.
 */
final class Spreadsheet
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $options = new Options;
            $options->setTempFolder(self::tempFolder());
            $options->setColumnWidthForRange(22, 1, max(1, count($headers)));
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($headers, (new Style)->setFontBold()->setBackgroundColor('EFEBE3')));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_values($row)));
            }

            $writer->close();
        }, $filename.'-'.now()->format('Y-m-d-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Lee la primera hoja y devuelve las filas como [encabezado normalizado => valor].
     * Los encabezados se comparan sin tildes ni mayúsculas («Código» = «codigo»).
     *
     * @return list<array<string, string>>
     */
    public static function read(string $path, string $extension): array
    {
        $xlsxOptions = new XlsxOptions;
        $xlsxOptions->setTempFolder(self::tempFolder());
        $reader = strtolower($extension) === 'csv' ? new CsvReader(self::csvOptions($path)) : new XlsxReader($xlsxOptions);
        $reader->open($path);
        $rows = [];
        $headers = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $values = array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : trim((string) $value), $row->toArray());

                if ($headers === null) {
                    $headers = array_map(self::key(...), $values);

                    continue;
                }

                if (implode('', $values) === '') {
                    continue;
                }

                $rows[] = array_combine($headers, array_pad(array_slice($values, 0, count($headers)), count($headers), ''));
            }

            break;
        }

        $reader->close();

        return $rows;
    }

    /**
     * Carpeta temporal propia dentro de storage. En Windows, el servidor de PHP puede no
     * tener la carpeta temporal del sistema y openspout caería en C:\WINDOWS (sin permiso).
     */
    private static function tempFolder(): string
    {
        $folder = storage_path('framework/cache/spreadsheets');

        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        return $folder;
    }

    /** Encabezado normalizado: minúsculas, sin tildes y con guion bajo. */
    public static function key(string $header): string
    {
        return (string) str($header)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_');
    }

    /** CSV de Excel en español usa «;»; se detecta con la primera línea. */
    private static function csvOptions(string $path): CsvOptions
    {
        $options = new CsvOptions;
        $handle = fopen($path, 'r') ?: throw new \RuntimeException('No se pudo leer el archivo.');
        $firstLine = (string) fgets($handle);
        fclose($handle);
        $options->FIELD_DELIMITER = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        return $options;
    }
}
