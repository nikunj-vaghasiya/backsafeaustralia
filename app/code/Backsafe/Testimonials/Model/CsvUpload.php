<?php
declare(strict_types=1);
namespace Backsafe\Testimonials\Model;

final class CsvUpload
{
    public function read(mixed $file, array $required): array
    {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file($file['tmp_name'] ?? '') || ($file['size'] ?? 0) > 2 * 1024 * 1024) {
            throw new \RuntimeException('Select a CSV file no larger than 2 MB.');
        }
        $h = fopen($file['tmp_name'], 'rb');
        if (!$h) { throw new \RuntimeException('Unable to open uploaded CSV.'); }
        try {
            $header = fgetcsv($h, 0, ',', '"', '');
            if (!$header) { throw new \RuntimeException('CSV has no header.'); }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
            $header = array_map(static fn($x) => trim((string)$x), $header);
            if (array_diff($required, $header) || count(array_unique($header)) !== count($header)) {
                throw new \RuntimeException('Unexpected CSV columns. Use the supplied import template.');
            }
            $rows = [];
            while (($values = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if ($values === [null]) { continue; }
                if (count($values) !== count($header)) { throw new \RuntimeException('CSV row does not match the header.'); }
                if (count($rows) >= 20000) { throw new \RuntimeException('CSV exceeds 20,000 rows.'); }
                $rows[] = array_combine($header, array_map(static fn($x) => (string)$x, $values));
            }
            return $rows;
        } finally { fclose($h); }
    }
}
