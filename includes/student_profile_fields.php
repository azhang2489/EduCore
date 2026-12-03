<?php
$studentFieldCareer = (int) ($studentFieldCareer ?? 0);
$studentFieldYear = (int) ($studentFieldYear ?? 1);
$studentFieldStatus = (string) ($studentFieldStatus ?? 'active');
$studentFieldHidden = (bool) ($studentFieldHidden ?? false);
$curriculumSubjects = isset($curriculumSubjects) && is_array($curriculumSubjects) ? $curriculumSubjects : [];
$completedSubjectSet = isset($completedSubjectSet) && is_array($completedSubjectSet) ? $completedSubjectSet : [];
$verifiedRequirementSet = isset($verifiedRequirementSet) && is_array($verifiedRequirementSet) ? $verifiedRequirementSet : [];
?>
<div data-student-profile-fields <?=$studentFieldHidden ? 'hidden' : ''?>>
    <label class="form-field"><span>Año cursado</span><select name="year_level" data-year-level><?php for($studentYearOption=1;$studentYearOption<=5;$studentYearOption++):?><option value="<?=$studentYearOption?>" <?=$studentFieldYear===$studentYearOption?'selected':''?>><?=$studentYearOption?>° año</option><?php endfor;?></select></label>
    <label class="form-field"><span>Estado académico</span><select name="student_status"><option value="active" <?=$studentFieldStatus==='active'?'selected':''?>>Activo</option><option value="inactive" <?=$studentFieldStatus==='inactive'?'selected':''?>>Inactivo</option><option value="graduated" <?=$studentFieldStatus==='graduated'?'selected':''?>>Graduado</option></select></label>
    <?php if($curriculumSubjects):?>
    <details class="form-field form-field-wide curriculum-history">
        <summary>Registrar materias ya completadas del plan</summary>
        <p class="form-hint">Marca materias cursadas y completadas anteriormente, incluidas las convalidadas. Estas completaciones habilitan sus materias dependientes.</p>
        <fieldset class="course-checks"><legend>Materias completadas</legend><?php foreach($curriculumSubjects as $subject):$subjectId=(int)$subject['id'];$isCompleted=isset($completedSubjectSet[$subjectId]);?>
            <label data-course-career="<?=(int)$subject['career_id']?>" <?=((int)$subject['career_id']===$studentFieldCareer?'':'hidden')?>><?php if($isCompleted):?><input type="checkbox" data-completed-subject-id="<?=$subjectId?>" checked disabled><?php else:?><input type="checkbox" name="completed_subject_ids[]" value="<?=$subjectId?>" data-completed-subject-id="<?=$subjectId?>"><?php endif;?><span><?=e($subject['career_name'])?> · <?=e($subject['code'])?> · <?=e($subject['name'])?> (año <?=(int)$subject['year_level']?>)<?=$isCompleted?' · completada':''?></span></label>
        <?php endforeach;?></fieldset>
    </details>
    <?php $externalSubjects=array_filter($curriculumSubjects,static fn($subject)=>!empty($subject['external_requirement']));if($externalSubjects):?>
    <details class="form-field form-field-wide curriculum-history">
        <summary>Verificar requisitos externos de los planes</summary>
        <p class="form-hint">Confirma manualmente estos requisitos externos antes de permitir la matrícula correspondiente.</p>
        <fieldset class="course-checks"><legend>Requisitos por verificar</legend><?php foreach($externalSubjects as $subject):$subjectId=(int)$subject['id'];$isVerified=isset($verifiedRequirementSet[$subjectId]);?>
            <label data-course-career="<?=(int)$subject['career_id']?>" <?=((int)$subject['career_id']===$studentFieldCareer?'':'hidden')?>><?php if($isVerified):?><input type="checkbox" data-verified-subject-id="<?=$subjectId?>" checked disabled><?php else:?><input type="checkbox" name="verified_requirement_ids[]" value="<?=$subjectId?>" data-verified-subject-id="<?=$subjectId?>"><?php endif;?><span><?=e($subject['career_name'])?> · <?=e($subject['code'])?> · <?=e($subject['external_requirement'])?><?=$isVerified?' · verificado':''?></span></label>
        <?php endforeach;?></fieldset>
    </details>
    <?php endif;endif;?>
</div>
