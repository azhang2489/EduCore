<?php
$role = isset($role) ? (string) $role : '';
$isSystemAdmin = isset($isSystemAdmin) && (bool) $isSystemAdmin;
$enrollmentPeriodOpen = isset($enrollmentPeriodOpen) && (bool) $enrollmentPeriodOpen;
$verifiedRequirementSet = isset($verifiedRequirementSet) && is_array($verifiedRequirementSet) ? $verifiedRequirementSet : [];
$availableCourses = isset($availableCourses) && is_array($availableCourses) ? $availableCourses : [];
$enrolledCourseIds = isset($enrolledCourseIds) && is_array($enrolledCourseIds) ? $enrolledCourseIds : [];
$studentProfile = isset($studentProfile) && is_array($studentProfile) ? $studentProfile : null;
$enrollmentCount = (int) ($enrollmentCount ?? 0);
?>
<div class="page-heading"><div><p class="eyebrow">GESTIÓN ACADÉMICA</p><h1>Matrículas</h1><p class="page-subtitle">Inscripción a cursos durante el período habilitado.</p></div><span class="role-badge"><?=$enrollmentPeriodOpen?'Período abierto':'Período cerrado'?></span></div>
<?php if($isSystemAdmin):?>
<article class="panel-card edit-panel">
    <h2>Período de matrícula</h2>
    <p><?=$enrollmentPeriodOpen?'Los estudiantes pueden gestionar sus matrículas.':'Los estudiantes no pueden matricularse mientras el período esté cerrado.'?></p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="enrollment_period_toggle">
        <input type="hidden" name="return_page" value="enrollments">
        <input type="hidden" name="is_open" value="<?=$enrollmentPeriodOpen?'0':'1'?>">
        <button class="<?=$enrollmentPeriodOpen?'button-secondary':'button-primary'?>" type="submit"><?=$enrollmentPeriodOpen?'Cerrar período':'Abrir período'?></button>
    </form>
</article>
<?php elseif($role!=='student'):?>
<article class="panel-card welcome-panel"><p class="eyebrow">MATRÍCULAS ACTIVAS</p><h2><?=$enrollmentCount?></h2><p><?=$enrollmentPeriodOpen?'El período está abierto para estudiantes.':'El período de matrícula está cerrado.'?></p></article>
<?php endif;?>
<?php if($role==='student'):?>
    <?php if(!$studentProfile):?>
<article class="panel-card empty-state">No tienes un perfil de estudiante activo. Contacta al administrador de tu carrera.</article>
    <?php elseif(!$enrollmentPeriodOpen):?>
<article class="panel-card welcome-panel"><p class="eyebrow">PERÍODO CERRADO</p><h2>La matrícula no está disponible</h2><p>El Administrador de Sistema habilitará esta sección cuando abra el período de matrícula.</p></article>
    <?php endif;?>
    <?php if($studentProfile && $enrolledCourseIds):?>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Tus cursos matriculados</h2><p><?=count($enrolledCourseIds)?> de 5 cursos</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>CÓDIGO</th><th>MATERIA</th><th>ESTADO</th></tr></thead><tbody>
        <?php foreach($availableCourses as $course):if(!in_array((int)$course['id'],$enrolledCourseIds,true))continue;?>
<tr><td><?=e($course['code'])?></td><td><?=e($course['name'])?></td><td><?=e($course['status']==='active'?'Activo':'Inactivo')?></td></tr>
        <?php endforeach;?>
</tbody></table></div></article>
    <?php endif;?>
    <?php if($studentProfile && $enrollmentPeriodOpen):?>
<article class="panel-card edit-panel">
    <h2>Seleccionar cursos</h2>
    <p class="form-hint">Puedes matricularte en un máximo de cinco cursos. Los requisitos del plan, el año cursado y los cupos se verifican al guardar.</p>
    <form method="post" class="form-grid app-form">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="enrollment_save">
        <input type="hidden" name="return_page" value="enrollments">
        <fieldset class="form-field form-field-wide course-checks"><legend>Materias ofertadas</legend>
            <?php foreach($availableCourses as $course):$isCurrent=in_array((int)$course['id'],$enrolledCourseIds,true);$courseDisabled=!$course['can_enroll']&&!$isCurrent;?>
            <label>
                <input type="checkbox" name="course_ids[]" value="<?=(int)$course['id']?>" <?=$isCurrent?'checked':''?> <?=$courseDisabled?'disabled':''?>>
                <span><?=e($course['code'])?> · <?=e($course['name'])?><?php if($course['curriculum_code']):?> <small>(plan <?=e($course['curriculum_code'])?>)</small><?php endif;?> <small><?=$course['enrolled']?> / <?=$course['capacity']?> cupos</small>
                    <?php if($course['missing_prerequisites']):?><small>Requiere completar: <?=e(implode(', ',array_map(static fn($r)=>$r['code'].' '.$r['name'],$course['missing_prerequisites'])))?>.</small><?php endif;?>
                    <?php if($course['corequisites']):?><small>Debe matricularse junto con: <?=e(implode(', ',array_map(static fn($r)=>$r['code'].' '.$r['name'],$course['corequisites'])))?>.</small><?php endif;?>
                    <?php if($course['already_completed']):?><small>Esta materia ya está registrada como completada.</small><?php endif;?>
                    <?php if((int)($course['minimum_year_level']??0)>0):?><small>Disponible desde el año cursado <?=(int)$course['minimum_year_level']?>.</small><?php endif;?>
                    <?php if(!empty($course['external_requirement'])&&!isset($verifiedRequirementSet[(int)$course['curriculum_subject_id']])):?><small>Requisito externo pendiente: <?=e($course['external_requirement'])?>.</small><?php endif;?>
                    <?php if(!$isCurrent && (int)$course['enrolled'] >= (int)$course['capacity']):?><small>Sin cupos disponibles.</small><?php endif;?>
                </span>
            </label>
            <?php endforeach;?>
        </fieldset>
        <?php if(!$availableCourses):?><p class="empty-state">No hay cursos ofertados para tu carrera.</p><?php endif;?>
        <div class="form-actions"><button class="button-primary" type="submit">Guardar matrícula</button></div>
    </form>
</article>
    <?php endif;?>
<?php endif;?>
