<?php

namespace App\Modules\Staffing\Exports;

use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use RuntimeException;

/**
 * El horario de trabajo en PDF (HT-02), sobre la hoja que genera el SII. `Resources/horario-de-trabajo.pdf` es esa hoja sin
 * datos: sus líneas, colores, logotipos y rótulos no se tocan. Aquí solo se cambian sus variables (`{nombre}`, `{rfc}`…) y
 * se escribe cada clase en las mismas coordenadas, tipografía y tamaño que usa el SII. Lo que no cabe se reduce y, al
 * final, se recorta. Con más de siete renglones sale otra hoja con el mismo encabezado.
 *
 * Las horas de preparación, apoyo a la docencia (sus seis renglones, desde 0) y actividades administrativas son opcionales:
 * sin ellas, sus renglones y sus subtotales van en blanco, y los totales suman lo que la hoja lleva (HT-03).
 *
 * @phpstan-type ClassRow array{subject: string, code: string, group: string, students: ?int, room: string, level: string, career: string, days: array<int, array{string, string}>, starts: string}
 * @phpstan-type Days array<int, array{string, string}>
 * @phpstan-type AdminRow array{position: string, unit: string, days: Days}
 * @phpstan-type SheetData array{fields: array<string, string>, classes: list<ClassRow>, preparation?: Days, support?: array<int, Days>, admin?: list<AdminRow>}
 */
final class WorkScheduleSheet
{
    private const string TEMPLATE = __DIR__.'/../Resources/horario-de-trabajo.pdf';

    private const int ROWS = 7;

    private const float FIRST_ROW = 375.03;

    private const float ROW_HEIGHT = 11.34;

    /** La x de cada día, de lunes a sábado, y la del total. */
    private const array DAYS = [1 => 430.87, 487.56, 544.25, 600.94, 657.64, 714.33];

    private const float TOTAL = 771.02;

    private const int ADMIN_ROWS = 5;

    /** Las x de lunes a sábado y del total en los demás renglones, y la y de cada uno. */
    private const array PREPARATION = [1 => 428.03, 484.72, 541.42, 598.11, 654.80, 711.50, 768.19];

    private const array SUBTOTAL = [1 => 439.37, 496.06, 552.76, 609.45, 666.14, 722.83, 779.53];

    private const array SUPPORT = [1 => 428.03, 484.72, 538.58, 595.28, 651.97, 717.17, 773.86];

    private const array SUPPORT_ROWS = [255.97, 247.47, 238.97, 230.46, 221.96, 213.45];

    private const array SUMS = [1 => 433.70, 490.39, 547.09, 600.94, 657.64, 722.83, 773.86];

    private const array ADMIN = [1 => 433.70, 490.39, 547.09, 600.94, 657.64, 714.33, 773.86];

    /** Ancho y tamaño de letra de cada variable, en puntos: hasta dónde llega su casilla. */
    private const array FIELDS = [
        'nombre' => [270, 8.0], 'nombre_firma' => [225, 9.0], 'rfc' => [340, 8.0], 'escolaridad' => [300, 8.0], 'titulado' => [25, 8.0],
        'unidad' => [290, 8.0], 'periodo' => [200, 8.0], 'plazas' => [276, 8.0], 'tipo_nombramiento' => [90, 8.0], 'horas_nombramiento' => [18, 8.0],
        'tarjeta' => [160, 8.0], 'ingreso_sep' => [150, 8.0], 'ingreso_instituto' => [150, 8.0], 'fecha_registro' => [210, 8.0], 'director' => [185, 9.0],
    ];

    private FontMetrics $metrics;

    public function __construct()
    {
        $this->metrics = (new Dompdf)->getFontMetrics();
    }

    /**
     * @param  SheetData  $data
     */
    public function render(array $data): string
    {
        $template = file_get_contents(self::TEMPLATE);

        if ($template === false || preg_match_all('/(\d+) 0 obj\n(.*?)\nendobj/s', $template, $matches) === false || $matches[1] === []) {
            throw new RuntimeException('No se pudo leer la hoja del horario de trabajo.');
        }

        /** @var array<int, string> $objects */
        $objects = array_combine(array_map(intval(...), $matches[1]), $matches[2]);
        [$pageId, $contentId] = [4, 5];
        $content = substr($objects[$contentId], strpos($objects[$contentId], "stream\n") + 7, -strlen("\nendstream"));
        $page = $objects[$pageId];
        $kids = [];
        $next = max(array_keys($objects)) + 1;

        $classes = array_chunk($data['classes'], self::ROWS);
        $admin = array_chunk($data['admin'] ?? [], self::ADMIN_ROWS);
        $hours = $this->hours($data);

        foreach (range(0, max(1, count($classes), count($admin)) - 1) as $index) {
            [$pageKey, $contentKey] = $index === 0 ? [$pageId, $contentId] : [$next++, $next++];
            $stream = (string) gzcompress($this->fill($content, $data['fields'], [$this->cells($classes[$index] ?? []), $hours, $this->adminRows($admin[$index] ?? [])]));
            $objects[$contentKey] = '<</Filter/FlateDecode/Length '.strlen($stream).">>\nstream\n{$stream}\nendstream";
            $objects[$pageKey] = str_replace("/Contents {$contentId} 0 R", "/Contents {$contentKey} 0 R", $page);
            $kids[] = "{$pageKey} 0 R";
        }

        $objects[2] = '<</Count '.count($kids).'/Kids['.implode(' ', $kids).']/Type/Pages>>';

        return self::assemble($objects);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $cells
     */
    private function fill(string $content, array $fields, array $cells): string
    {
        $replace = ['{celdas}' => implode("\n", array_filter($cells))];

        foreach (self::FIELDS as $name => [$width, $size]) {
            // La fecha de registro es lo único que el SII no escribe en mayúsculas.
            $text = self::encode($fields[$name] ?? '', upper: $name !== 'fecha_registro');
            $scale = min(1, $width / max(1, $this->width($text, $size, 'bold')));
            // La letra de la hoja no cambia: lo que no cabe en su casilla se angosta (Tz), sin tocar el rótulo.
            $replace['({'.$name.'}) Tj'] = $scale < 1
                ? sprintf('%.1F Tz (%s) Tj 100 Tz', $scale * 100, self::escape($text))
                : '('.self::escape($text).') Tj';
        }

        return strtr($content, $replace);
    }

    /**
     * @param  list<ClassRow>  $rows
     */
    private function cells(array $rows): string
    {
        $out = [];

        foreach ($rows as $index => $row) {
            $y = self::FIRST_ROW - $index * self::ROW_HEIGHT;
            $out[] = $this->text(19.84, $y, $row['subject'], 139);
            // El SII separa la clave y la letra del grupo con espacios.
            $out[] = $this->text(164.41, $y, str_pad($row['code'], 11).$row['group'], 40);
            $out[] = $this->text(221.10, $y, (string) $row['students'], 28);
            $out[] = $this->text(260.79, $y, $row['room'], 24);
            $out[] = $this->text(306.14, $y, $row['level'], 20);
            $out[] = $this->text(340.16, $y, 'E', 20);
            $out[] = $this->text(385.51, $y, $row['career'], 39);

            foreach ($row['days'] as $day => [$start, $end]) {
                $out[] = $this->text(self::DAYS[$day], $y - 0.85, "{$start}-{$end}", 50, 7.5);
            }

            $out[] = $this->text(self::TOTAL, $y - 0.85, $row['days'] === [] ? '' : self::amount(array_sum(self::perDay([$row['days']]))), 40, 7.5);
        }

        return implode("\n", array_filter($out));
    }

    /**
     * La preparación, el apoyo a la docencia y los subtotales y totales, que cuentan todas las clases aunque la hoja siga
     * en otra.
     *
     * @param  SheetData  $data
     */
    private function hours(array $data): string
    {
        $preparation = $data['preparation'] ?? [];
        $support = $data['support'] ?? [];
        $admin = $data['admin'] ?? [];
        $academic = self::perDay([...array_column($data['classes'], 'days'), $preparation]);
        $supported = self::perDay($support);
        $positions = self::perDay(array_column($admin, 'days'));
        $out = [];

        if ($preparation !== []) {
            $out[] = $this->days(self::PREPARATION, 297.64, $preparation, 5.0);
            $out[] = $this->text(self::PREPARATION[7], 297.64, self::amount(array_sum(self::perDay([$preparation]))), 40, 5.0);
        }

        $out[] = $this->sums(self::SUBTOTAL, 287.15, $academic, 'F2');

        foreach ($support as $row => $days) {
            $out[] = $this->days(self::SUPPORT, self::SUPPORT_ROWS[$row], $days);
            $out[] = $this->text(self::SUPPORT[7], self::SUPPORT_ROWS[$row], self::amount(array_sum(self::perDay([$days]))), 40, font: 'F1');
        }

        $academicAndSupport = self::perDay([], $academic, $supported);
        $out[] = array_key_exists('support', $data) ? $this->sums(self::SUMS, 198.71, $supported, blankSaturday: true) : '';
        $out[] = $this->sums(self::SUMS, 190.78, $academicAndSupport);
        $out[] = $admin === [] ? '' : $this->sums(self::SUMS, 107.15, $positions, 'F2', blankSaturday: true);
        $out[] = $this->sums(self::SUMS, 100.07, self::perDay([], $academicAndSupport, $positions), 'F2', blankSaturday: true);

        return implode("\n", array_filter($out));
    }

    /**
     * @param  list<AdminRow>  $rows
     */
    private function adminRows(array $rows): string
    {
        $out = [];

        foreach ($rows as $index => $row) {
            $y = 148.26 - $index * 8.505;
            $out[] = $this->text(14.17, $y, $row['position'], 170);
            $out[] = $this->text(189.92, $y, $row['unit'], 236);
            $out[] = $this->days(self::ADMIN, $y, $row['days']);
            $out[] = $this->text(self::ADMIN[7], $y, self::amount(array_sum(self::perDay([$row['days']]))), 40);
        }

        return implode("\n", array_filter($out));
    }

    /**
     * @param  array<int, float>  $columns
     * @param  Days  $days
     */
    private function days(array $columns, float $y, array $days, float $size = 7.0): string
    {
        return implode("\n", array_map(fn (int $day, array $block): string => $this->text($columns[$day], $y, "{$block[0]}-{$block[1]}", 50, $size), array_keys($days), $days));
    }

    /**
     * Un renglón de sumas, de lunes a sábado y el total. El SII deja en blanco el sábado sin horas de algunos renglones.
     *
     * @param  array<int, float>  $columns
     * @param  array<int, int>  $minutes
     */
    private function sums(array $columns, float $y, array $minutes, string $font = 'F1', bool $blankSaturday = false): string
    {
        $out = [$this->text($columns[7], $y, self::amount(array_sum($minutes)), 40, font: $font)];

        foreach ($minutes as $day => $amount) {
            $out[] = $day === 6 && $amount === 0 && $blankSaturday ? '' : $this->text($columns[$day], $y, self::amount($amount), 40, font: $font);
        }

        return implode("\n", array_filter($out));
    }

    /**
     * Los minutos de cada día, de lunes a sábado: los de unos renglones de horas más otras sumas.
     *
     * @param  array<int, Days>  $rows
     * @param  array<int, int>  ...$sums
     * @return array<int, int>
     */
    private static function perDay(array $rows, array ...$sums): array
    {
        $minutes = array_fill(1, 6, 0);

        foreach ($rows as $days) {
            foreach ($days as $day => [$start, $end]) {
                $minutes[$day] += self::minutes($end) - self::minutes($start);
            }
        }

        foreach ($sums as $sum) {
            foreach ($sum as $day => $amount) {
                $minutes[$day] += $amount;
            }
        }

        return $minutes;
    }

    private static function amount(int $minutes): string
    {
        return (string) round($minutes / 60, 2);
    }

    private function text(float $x, float $y, string $text, float $width, float $size = 7.0, string $font = 'F2'): string
    {
        $text = self::encode($text);

        if ($text === '') {
            return '';
        }

        $size = max(min($size, 5.0), min($size, $size * $width / max(0.1, $this->width($text, $size))));

        while (strlen($text) > 1 && $this->width($text, $size) > $width + 0.1) {
            $text = rtrim(substr($text, 0, -2)).'.';
        }

        return sprintf('q 0 g BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET Q', $font, $size, $x, $y, self::escape($text));
    }

    private function width(string $encoded, float $size, string $weight = 'normal'): float
    {
        return $this->metrics->getTextWidth(mb_convert_encoding($encoded, 'UTF-8', 'Windows-1252'), $this->metrics->getFont('Helvetica', $weight), $size);
    }

    /** En mayúsculas, salvo que se pida lo contrario, y en la codificación de la hoja (WinAnsi), sin caracteres de control. */
    private static function encode(string $text, bool $upper = true): string
    {
        return (string) preg_replace('/[\x00-\x1F]+/', ' ', mb_convert_encoding($upper ? mb_strtoupper(trim($text)) : trim($text), 'Windows-1252', 'UTF-8'));
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }

    /**
     * @param  array<int, string>  $objects
     */
    private static function assemble(array $objects): string
    {
        ksort($objects);
        $pdf = "%PDF-1.7\n";
        $xref = "0000000000 65535 f \n";

        foreach ($objects as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }

        $size = count($objects) + 1;

        return $pdf."xref\n0 {$size}\n{$xref}trailer\n<</Root 1 0 R/Info 3 0 R/Size {$size}>>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
