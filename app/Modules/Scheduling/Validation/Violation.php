<?php

namespace App\Modules\Scheduling\Validation;

use App\Modules\Scheduling\Enums\ConflictSeverity;

/**
 * Lo que una regla encontró: su id (`HC-xx`, `SC-xx`), su gravedad, el mensaje en español para el usuario, de qué se
 * trata (`group`, `teacher` o `room` con su id), el grupo afectado (un choque entre dos grupos da una violación por
 * cada uno, para que cada departamento y carrera lo cuente) y el detalle (`related`) que la pantalla puede mostrar
 * sin recalcular. Es la forma de una fila de `schedule_conflicts`.
 *
 * Toda violación que nace de una sesión lleva su id en `related.session_id` (y `other_session_id` si choca con la
 * sesión de otro grupo): el editor marca con eso la sesión en la semana y en su cajón. Las de totales (HC-07, HC-08,
 * HC-12, HC-13) y el núcleo sin combinación de HC-03 son del grupo y no lo llevan.
 */
final readonly class Violation
{
    /**
     * @param  'group'|'teacher'|'room'  $subjectType
     * @param  array<string, mixed>  $related
     */
    public function __construct(
        public string $rule,
        public ConflictSeverity $severity,
        public string $message,
        public string $subjectType,
        public string $subjectId,
        public ?string $groupId = null,
        public array $related = [],
    ) {}

    /**
     * Choque duro.
     *
     * @param  'group'|'teacher'|'room'  $subjectType
     * @param  array<string, mixed>  $related
     */
    public static function hard(string $rule, string $message, string $subjectType, string $subjectId, ?string $groupId = null, array $related = []): self
    {
        return new self($rule, ConflictSeverity::Hard, $message, $subjectType, $subjectId, $groupId, $related);
    }

    /**
     * Aviso (regla blanda, o dura que solo se reporta mientras se acomoda).
     *
     * @param  'group'|'teacher'|'room'  $subjectType
     * @param  array<string, mixed>  $related
     */
    public static function soft(string $rule, string $message, string $subjectType, string $subjectId, ?string $groupId = null, array $related = []): self
    {
        return new self($rule, ConflictSeverity::Soft, $message, $subjectType, $subjectId, $groupId, $related);
    }

    /**
     * La misma violación con otra gravedad (RC-01: el estado de la regla decide si bloquea o avisa).
     */
    public function withSeverity(ConflictSeverity $severity): self
    {
        return $severity === $this->severity ? $this : new self($this->rule, $severity, $this->message, $this->subjectType, $this->subjectId, $this->groupId, $this->related);
    }

    /**
     * Llave para no repetir la misma violación: regla, sujeto, grupo, mensaje y las sesiones que la causan (dos sesiones
     * contiguas del mismo grupo que chocan con la misma sesión de otro dan el mismo mensaje, pero son dos choques).
     */
    public function key(): string
    {
        return implode('|', [
            $this->rule, $this->subjectType, $this->subjectId, $this->groupId ?? '', $this->message,
            (string) ($this->related['session_id'] ?? ''), (string) ($this->related['other_session_id'] ?? ''),
        ]);
    }
}
