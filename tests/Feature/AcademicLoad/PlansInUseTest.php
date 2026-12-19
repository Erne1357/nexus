<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Actions\Proposals\StartCareerProposal;
use App\Modules\AcademicLoad\Queries\DemandBoardQuery;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Demand\Models\DemandForecast;
use App\Modules\Demand\Rules\DemandSettings;
use App\Modules\Students\Models\Student;

/*
| CV20: un plan inactivo con alumnos activos sigue en la propuesta de carrera y en «Demanda por materia».
*/

beforeEach(function () {
    $this->term = Term::factory()->create(['code' => '20271']);
    $this->modality = modalityOf('PRES');
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => $this->modality->id]);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->career = Career::factory()->create(['code' => 'ISC']);
    CareerCampus::factory()->create(['career_id' => $this->career->id, 'campus_id' => $this->campus->id]);
    $this->kept = StudyPlan::factory()->inactive()->create(['career_id' => $this->career->id, 'code' => 'P-VIVO']);
    $this->closed = StudyPlan::factory()->inactive()->create(['career_id' => $this->career->id, 'code' => 'P-CERRADO']);
    Student::factory()->for($this->kept)->create(['campus_id' => $this->campus->id]);
});

it('CV20: la propuesta de carrera trae las materias de un plan inactivo con alumnos activos', function () {
    placeInPlan($this->kept, Subject::factory()->create(['code' => 'A-VIVA']));
    placeInPlan($this->closed, Subject::factory()->create(['code' => 'B-CERRADA']));

    $proposal = app(StartCareerProposal::class)->handle($this->term, $this->modality, $this->career, User::factory()->create());

    expect($proposal->items()->with('subject')->get()->pluck('subject.code')->unique()->values()->all())->toBe(['A-VIVA']);
});

it('CV20: Demanda por materia toma el semestre de un plan inactivo con alumnos activos', function () {
    $dept = Department::factory()->create();
    $subject = Subject::factory()->create(['department_id' => $dept->id, 'code' => 'SCD-1027']);
    placeInPlan($this->kept, $subject, 5);
    DemandForecast::factory()->create([
        'term_id' => $this->term->id, 'modality_id' => $this->modality->id, 'career_id' => $this->career->id,
        'subject_id' => $subject->id, 'campus_id' => $this->campus->id, 'eligible_students' => 30, 'expected_students' => 28, 'suggested_groups' => 1,
    ]);

    $board = app(DemandBoardQuery::class)->forCareer($this->term, $this->modality, $this->career, new DemandSettings(highlightThreshold: 20));

    expect($board->subject('SCD-1027')->semester)->toBe(5);
});
