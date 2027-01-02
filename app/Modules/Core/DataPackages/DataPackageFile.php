<?php

namespace App\Modules\Core\DataPackages;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Un paquete de datos leído de su archivo YAML (ADR-0042): `motivo` (obligatorio), `usuario` (opcional; `--user` manda) y
 * `operaciones` (lista no vacía; cada una con su `tipo` y sus campos). Guarda el nombre del archivo y la huella sha256 de
 * los bytes que leyó. Solo revisa la forma del paquete; los campos de cada operación los valida ApplyDataPackage con las
 * reglas de su tipo.
 *
 * Las claves de negocio son texto y van entre comillas. Un número en una operación (`periodo: 20271`, `salon: 1_01`,
 * `0x1F`, `1.50`) se rechaza: YAML ya lo convirtió (`1_01` es 101) y pasarlo a texto cambiaría la clave en silencio. Las
 * fechas sin comillas llegan como fecha y el tipo que pide texto las rechaza.
 */
final readonly class DataPackageFile
{
    /**
     * @param  list<array<string, mixed>>  $operations
     */
    private function __construct(
        public string $name,
        public string $sha256,
        public string $reason,
        public ?string $user,
        public array $operations,
    ) {}

    /**
     * @throws InvalidDataPackage si el archivo no se lee, no es YAML o no tiene la forma de un paquete
     */
    public static function read(string $path): self
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new InvalidDataPackage("No se encontró el archivo: {$path}");
        }

        try {
            $data = Yaml::parse($content, Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            throw new InvalidDataPackage("El archivo no es YAML válido: {$e->getMessage()}", previous: $e);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new InvalidDataPackage('El paquete debe ser un mapa con «motivo» y «operaciones».');
        }

        $unknown = array_diff(array_keys($data), ['motivo', 'usuario', 'operaciones']);

        if ($unknown !== []) {
            throw new InvalidDataPackage('El paquete tiene un campo desconocido «'.implode('», «', $unknown).'»: solo lleva «motivo», «usuario» y «operaciones».');
        }

        $reason = is_string($data['motivo'] ?? null) ? trim($data['motivo']) : '';

        if ($reason === '') {
            throw new InvalidDataPackage('El paquete necesita un «motivo»: por qué se cambian estos datos.');
        }

        $user = $data['usuario'] ?? null;

        if ($user !== null && (! is_string($user) || trim($user) === '')) {
            throw new InvalidDataPackage('«usuario» debe ser el nombre de usuario de quien corre el paquete.');
        }

        $operations = $data['operaciones'] ?? null;

        if (! is_array($operations) || $operations === [] || ! array_is_list($operations)) {
            throw new InvalidDataPackage('El paquete necesita «operaciones»: una lista con al menos una operación.');
        }

        foreach ($operations as $i => $operation) {
            if (! is_array($operation) || ($operation !== [] && array_is_list($operation))) {
                throw new InvalidDataPackage('operación '.($i + 1).': debe ser un mapa con «tipo» y sus campos.', $i + 1);
            }

            if (! is_string($operation['tipo'] ?? null) || $operation['tipo'] === '') {
                throw new InvalidDataPackage('operación '.($i + 1).': falta «tipo».', $i + 1);
            }

            $numbers = self::numbersIn($operation);

            if ($numbers !== []) {
                $field = array_key_first($numbers);

                throw new InvalidDataPackage('operación '.($i + 1).": «{$field}» es un número ({$numbers[$field]}): ponga la clave entre comillas, tal como está escrita ({$field}: \"…\").", $i + 1);
            }
        }

        return new self(basename($path), hash('sha256', $content), $reason, $user === null ? null : trim($user), $operations);
    }

    /**
     * Los enteros y decimales que YAML encontró sin comillas, por su ruta (`grupo.codigo`, `grupos.0.materia`).
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, int|float>
     */
    private static function numbersIn(array $data, string $prefix = ''): array
    {
        $numbers = [];

        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (is_array($value)) {
                $numbers += self::numbersIn($value, $path);
            } elseif (is_int($value) || is_float($value)) {
                $numbers[$path] = $value;
            }
        }

        return $numbers;
    }
}
