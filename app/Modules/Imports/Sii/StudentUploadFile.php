<?php

namespace App\Modules\Imports\Sii;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Los tres archivos de una subida de alumnos y kárdex (tarea 1.237). Cada uno llega como CSV o dentro de un ZIP, porque la
 * historia completa pesa más de lo que acepta una subida, y queda descomprimido en el disco `imports` (fuera de git).
 */
enum StudentUploadFile: string
{
    case Students = 'students';
    case History = 'history';
    case Selection = 'selection';

    /** Lo más que puede pesar un archivo descomprimido: la historia completa pesa 245 MB. */
    private const int MAX_BYTES = 700 * 1024 * 1024;

    public function file(): SiiFile
    {
        return match ($this) {
            self::Students => SiiFile::Alumnos,
            self::History => SiiFile::HistoriaAlumno,
            self::Selection => SiiFile::SeleccionMaterias,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Students => 'Alumnos',
            self::History => 'Historia de calificaciones',
            self::Selection => 'Selección de materias (opcional)',
        };
    }

    public function table(): string
    {
        return "student_upload_{$this->value}";
    }

    /**
     * Las columnas que se guardan para el procedimiento; nunca el NIP, la CURP ni el domicilio.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        return match ($this) {
            self::Students => ['no_de_control', 'carrera', 'reticula', 'especialidad', 'semestre', 'estatus_alumno', 'apellido_paterno', 'apellido_materno', 'nombre_alumno', 'campus'],
            self::History => ['periodo', 'no_de_control', 'materia', 'grupo', 'calificacion', 'tipo_evaluacion', 'estatus_materia'],
            self::Selection => ['periodo', 'no_de_control', 'materia', 'grupo', 'repeticion', 'status_seleccion'],
        };
    }

    public function path(string $directory): string
    {
        return Storage::disk('imports')->path("{$directory}/{$this->value}.csv");
    }

    /**
     * Guarda el archivo en la carpeta de la subida, descomprimido, y revisa que sea el que dice ser.
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $upload, string $directory): void
    {
        Storage::disk('imports')->makeDirectory($directory);
        $target = $this->path($directory);

        if (strtolower($upload->getClientOriginalExtension()) === 'zip') {
            $this->extract($upload->getRealPath(), $target);
        } elseif (! copy($upload->getRealPath(), $target)) {
            $this->reject('No se pudo guardar el archivo. Súbalo otra vez.');
        }

        if ((int) filesize($target) === 0) {
            $this->reject('El archivo está vacío.');
        }

        $missing = array_diff($this->columns(), (new SiiCsvReader($target, $this->file()))->header());

        if ($missing !== []) {
            $this->reject("No es el archivo {$this->file()->value} del SII: le falta la columna ".implode(', ', array_slice($missing, 0, 3)).'.');
        }
    }

    /**
     * El único CSV o TXT del ZIP. Se copia por partes y con tope, sin usar el nombre que trae dentro.
     *
     * @throws ValidationException
     */
    private function extract(string $path, string $target): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->reject('No se pudo abrir el ZIP.');
        }

        try {
            $entries = array_values(array_filter(
                range(0, $zip->numFiles - 1),
                fn (int $index): bool => preg_match('/\.(csv|txt)$/i', (string) $zip->getNameIndex($index)) === 1 && ! str_starts_with((string) $zip->getNameIndex($index), '__MACOSX/'),
            ));

            if (count($entries) !== 1) {
                $this->reject('El ZIP debe traer un solo archivo .csv o .txt.');
            }

            $in = $zip->getStreamIndex($entries[0]);
            $out = fopen($target, 'wb');

            if ($in === false || $out === false) {
                $this->reject('No se pudo leer el archivo del ZIP. Si tiene contraseña, quítesela.');
            }

            $copied = stream_copy_to_stream($in, $out, self::MAX_BYTES + 1);
            fclose($in);
            fclose($out);

            if ($copied === false || $copied > self::MAX_BYTES) {
                $this->reject('El archivo descomprimido pesa demasiado.');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @throws ValidationException
     */
    private function reject(string $message): never
    {
        throw ValidationException::withMessages([$this->value => $message]);
    }
}
