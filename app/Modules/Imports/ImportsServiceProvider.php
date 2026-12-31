<?php

namespace App\Modules\Imports;

use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Procedures\StoredProcedure;
use App\Modules\Imports\Console\BackfillKardexGroups;
use App\Modules\Imports\Console\ExportDemoFiles;
use App\Modules\Imports\Console\FillEmploymentRecordsCommand;
use App\Modules\Imports\Console\FillPositionCategoriesCommand;
use App\Modules\Imports\Console\FillStaffUnitsCommand;
use App\Modules\Imports\Console\MigrateSii;
use App\Modules\Imports\Enums\BatchStatus;
use App\Modules\Imports\Enums\ImportsPermission;
use App\Modules\Imports\Models\ImportBatch;
use App\Modules\Imports\Models\ImportMapping;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\SiiStep;
use App\Modules\Imports\Sii\Steps\AppointmentsStep;
use App\Modules\Imports\Sii\Steps\ArchiveStep;
use App\Modules\Imports\Sii\Steps\CampusMapStep;
use App\Modules\Imports\Sii\Steps\CareersStep;
use App\Modules\Imports\Sii\Steps\KardexStep;
use App\Modules\Imports\Sii\Steps\OrgChartStep;
use App\Modules\Imports\Sii\Steps\PositionsStep;
use App\Modules\Imports\Sii\Steps\RoomsStep;
use App\Modules\Imports\Sii\Steps\SeriationStep;
use App\Modules\Imports\Sii\Steps\StaffStep;
use App\Modules\Imports\Sii\Steps\StudentAccountsStep;
use App\Modules\Imports\Sii\Steps\StudentsStep;
use App\Modules\Imports\Sii\Steps\SubjectsStep;
use App\Modules\Imports\Sii\Steps\TeacherHistoryStep;
use App\Modules\Imports\Sii\Steps\TeachersStep;
use App\Modules\Imports\Sii\Steps\VerificationStep;
use App\Modules\Imports\Templates\CareersTemplate;
use App\Modules\Imports\Templates\DepartmentsTemplate;
use App\Modules\Imports\Templates\EvaluationsTemplate;
use App\Modules\Imports\Templates\ImportTemplate;
use App\Modules\Imports\Templates\KardexTemplate;
use App\Modules\Imports\Templates\OrgUnitsTemplate;
use App\Modules\Imports\Templates\PendingPlacementsTemplate;
use App\Modules\Imports\Templates\PendingPrerequisitesTemplate;
use App\Modules\Imports\Templates\PositionsTemplate;
use App\Modules\Imports\Templates\PrerequisitesTemplate;
use App\Modules\Imports\Templates\RoomsTemplate;
use App\Modules\Imports\Templates\StudentsTemplate;
use App\Modules\Imports\Templates\StudyPlansTemplate;
use App\Modules\Imports\Templates\SubjectAliasesTemplate;
use App\Modules\Imports\Templates\SubjectsTemplate;
use App\Modules\Imports\Templates\TeacherEmailsTemplate;
use App\Modules\Imports\Templates\TeacherHistoryTemplate;
use App\Modules\Imports\Templates\TeachersTemplate;
use App\Modules\Imports\Templates\TemplateRegistry;
use Illuminate\Contracts\Foundation\Application;

final class ImportsServiceProvider extends ModuleServiceProvider
{
    /**
     * Plantillas de importación, una por catálogo, todas en Templates/. La tarea que escribe una
     * plantilla la agrega aquí.
     *
     * @var list<class-string<ImportTemplate>>
     */
    private const array TEMPLATES = [
        DepartmentsTemplate::class,
        OrgUnitsTemplate::class,
        CareersTemplate::class,
        StudyPlansTemplate::class,
        SubjectsTemplate::class,
        PendingPlacementsTemplate::class,
        SubjectAliasesTemplate::class,
        PrerequisitesTemplate::class,
        PendingPrerequisitesTemplate::class,
        StudentsTemplate::class,
        KardexTemplate::class,
        TeachersTemplate::class,
        TeacherEmailsTemplate::class,
        PositionsTemplate::class,
        TeacherHistoryTemplate::class,
        EvaluationsTemplate::class,
        RoomsTemplate::class,
    ];

    /**
     * Pasos de la migración del SII, en el orden en que corren. Cada tarea que escribe un paso lo agrega aquí;
     * las pruebas los sustituyen ligando `sii.steps`. El archivo del SII original va primero, para que quede guardado
     * aunque un paso posterior se detenga, y la verificación contra ese original va al final, cuando ya se aplicó todo.
     *
     * @var list<class-string<SiiStep>>
     */
    public const array SII_STEPS = [
        ArchiveStep::class,
        OrgChartStep::class,
        CareersStep::class,
        SubjectsStep::class,
        SeriationStep::class,
        RoomsStep::class,
        CampusMapStep::class,
        TeachersStep::class,
        PositionsStep::class,
        StaffStep::class,
        TeacherHistoryStep::class,
        StudentsStep::class,
        KardexStep::class,
        StudentAccountsStep::class,
        AppointmentsStep::class,
        VerificationStep::class,
    ];

    public function register(): void
    {
        // Singleton porque es inmutable: guarda clases, y cada get() crea una plantilla nueva.
        $this->app->singleton(TemplateRegistry::class, fn (): TemplateRegistry => new TemplateRegistry(self::TEMPLATES));
    }

    /**
     * Los procedimientos de las cargas del SII (ADR-0044); su código vive en el repositorio privado `nexus-sp`.
     */
    public function procedures(): array
    {
        return [
            new StoredProcedure('sii_student_prepare', 1, 'd12291c8822ea3065db8bff3b2b4b1c74ad94a72ecc94783f7037bce3d61503d', 'Lee una subida de alumnos y kárdex del SII y la traduce a los datos de Nexus, sin escribir en ellos', 'La revisión y la aplicación deben leer los archivos igual'),
            new StoredProcedure('sii_student_review', 1, 'ec60cd551b71ebe2a165d2a58ce79759bf454ecf2a57ee289dc2bcc0c3d3f163', 'Revisa una subida de alumnos y kárdex y dice qué altas, cambios y bajas haría, sin escribir', 'Son dos millones de renglones; fila por fila en PHP tardaba más de dos horas'),
            new StoredProcedure('sii_student_apply', 1, '3fdcc6eb182f30ba796c7d7a6c052cd8b8c550dedcf85ae0ec7e06f5330ed43e', 'Aplica una subida revisada de alumnos y kárdex, en una sola transacción', 'Alumnos y calificaciones quedan como en el SII, completos o sin tocar'),
        ];
    }

    public function permissions(): array
    {
        return [ImportsPermission::class];
    }

    public function navigation(): array
    {
        return [
            new NavigationItem('Importaciones', 'imports.wizard', 'o-arrow-up-tray', NavigationArea::Administracion, group: NavigationGroup::Datos,
                ability: 'viewAny', arguments: [ImportBatch::class]),
            new NavigationItem('Alumnos y kárdex del SII', 'imports.sii-students', 'o-academic-cap', NavigationArea::Administracion, order: 3, group: NavigationGroup::Datos,
                ability: 'viewAny', arguments: [StudentUpload::class]),
        ];
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillKardexGroups::class, ExportDemoFiles::class, FillEmploymentRecordsCommand::class, FillPositionCategoriesCommand::class, FillStaffUnitsCommand::class, MigrateSii::class]);
        }

        // Como Navigation: se arma al arrancar, antes de la primera petición, para que Octane lo cree
        // una vez por worker y una plantilla mal declarada falle al arrancar y no al subir un lote.
        $this->app->booted(fn (Application $app): TemplateRegistry => $app->make(TemplateRegistry::class));
    }

    public function activityAttributes(): array
    {
        return [
            ImportBatch::class => ['status' => ['Estado', BatchStatus::class], 'template' => 'Plantilla', 'original_name' => 'Archivo', 'total_rows' => 'Filas', 'valid_rows' => 'Filas válidas', 'error_rows' => 'Filas con error', 'deactivate_missing' => 'Desactivar los que faltan'],
            ImportMapping::class => ['template' => 'Plantilla', 'columns' => 'Columnas'],
        ];
    }
}
