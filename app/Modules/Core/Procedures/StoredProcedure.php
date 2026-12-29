<?php

namespace App\Modules\Core\Procedures;

/**
 * Un procedimiento almacenado de una carga masiva (ADR-0044). Su código es privado (repositorio nexus-sp); aquí van su
 * nombre dentro del esquema `sp`, su versión, la huella del código aprobado, para qué sirve y por qué existe.
 */
final readonly class StoredProcedure
{
    public const string SCHEMA = 'sp';

    public function __construct(
        public string $name,
        public int $version,
        public string $sha256,
        public string $purpose,
        public string $reason,
    ) {}

    /**
     * La huella del código: sha256 con saltos de línea LF y uno solo al final. nexus-sp la calcula igual.
     */
    public static function fingerprint(string $sql): string
    {
        return hash('sha256', self::normalize($sql));
    }

    public static function normalize(string $sql): string
    {
        return rtrim(str_replace("\r\n", "\n", $sql))."\n";
    }
}
