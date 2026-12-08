<?php

namespace App\Modules\Scheduling\Validation\State;

/**
 * Un grupo en el estado que valida el validador: lo que las reglas necesitan de `groups`, con su modalidad (de la que
 * sale su perfil) y su campus (el lugar: salones, HC-03 por campus, traslados). `packageId` y `packageNumber` son el
 * paquete de primer semestre del que nace (DM-09) y cuál de los que abrió el campus; nulos en un grupo suelto.
 * `departmentId` es el departamento que imparte el grupo (GD-01; Group::teachingDepartmentId()): el de su carga y el
 * dueño de sus salones propios (HC-10).
 */
final readonly class StateGroup
{
    public function __construct(
        public string $id,
        public string $campusId,
        public string $modalityId,
        public string $subjectId,
        public string $departmentId,
        public string $ownerCareerId,
        public string $studyPlanId,
        public int $semester,
        public string $code,
        public ?string $teacherId,
        public int $capacity,
        public bool $isActive = true,
        public ?string $packageId = null,
        public ?int $packageNumber = null,
    ) {}

    public function withTeacher(?string $teacherId): self
    {
        return new self($this->id, $this->campusId, $this->modalityId, $this->subjectId, $this->departmentId, $this->ownerCareerId,
            $this->studyPlanId, $this->semester, $this->code, $teacherId, $this->capacity, $this->isActive, $this->packageId, $this->packageNumber);
    }
}
