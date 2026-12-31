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
 * Las horas de preparación, apoyo y puesto, y los subtotales que las suman, van en blanco mientras el SII no las dé (HT-03).
 *
 * @phpstan-type ClassRow array{subject: string, code: string, group: string, students: ?int, room: string, level: string, career: string, days: array<int, array{string, string}>, starts: string}
 * @phpstan-type SheetData array{fields: array<string, string>, classes: list<ClassRow>}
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

        foreach (array_chunk($data['classes'], self::ROWS) ?: [[]] as $index => $rows) {
            [$pageKey, $contentKey] = $index === 0 ? [$pageId, $contentId] : [$next++, $next++];
            $stream = (string) gzcompress($this->fill($content, $data['fields'], $rows));
            $objects[$contentKey] = '<</Filter/FlateDecode/Length '.strlen($stream).">>\nstream\n{$stream}\nendstream";
            $objects[$pageKey] = str_replace("/Contents {$contentId} 0 R", "/Contents {$contentKey} 0 R", $page);
            $kids[] = "{$pageKey} 0 R";
        }

        $objects[2] = '<</Count '.count($kids).'/Kids['.implode(' ', $kids).']/Type/Pages>>';

        return self::assemble($objects);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<ClassRow>  $rows
     */
    private function fill(string $content, array $fields, array $rows): string
    {
        $replace = ['{celdas}' => $this->cells($rows)];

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
            $minutes = 0;
            $out[] = $this->text(19.84, $y, $row['subject'], 139);
            // El SII separa la clave y la letra del grupo con espacios.
            $out[] = $this->text(164.41, $y, str_pad($row['code'], 11).$row['group'], 40);
            $out[] = $this->text(221.10, $y, (string) $row['students'], 28);
            $out[] = $this->text(260.79, $y, $row['room'], 24);
            $out[] = $this->text(306.14, $y, $row['level'], 20);
            $out[] = $this->text(340.16, $y, 'E', 20);
            $out[] = $this->text(385.51, $y, $row['career'], 39);

            foreach ($row['days'] as $day => [$start, $end]) {
                $minutes += self::minutes($end) - self::minutes($start);
                $out[] = $this->text(self::DAYS[$day], $y - 0.85, "{$start}-{$end}", 50, 7.5);
            }

            $out[] = $this->text(self::TOTAL, $y - 0.85, $minutes === 0 ? '' : (string) round($minutes / 60, 2), 40, 7.5);
        }

        return implode("\n", array_filter($out));
    }

    private function text(float $x, float $y, string $text, float $width, float $size = 7.0): string
    {
        $text = self::encode($text);

        if ($text === '') {
            return '';
        }

        $size = max(min($size, 5.0), min($size, $size * $width / max(0.1, $this->width($text, $size))));

        while (strlen($text) > 1 && $this->width($text, $size) > $width + 0.1) {
            $text = rtrim(substr($text, 0, -2)).'.';
        }

        return sprintf('q 0 g BT /F2 %.2F Tf %.2F %.2F Td (%s) Tj ET Q', $size, $x, $y, self::escape($text));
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
