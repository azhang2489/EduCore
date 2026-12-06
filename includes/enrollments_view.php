<?php
$role = isset($role) ? (string) $role : '';
$isSystemAdmin = isset($isSystemAdmin) && (bool) $isSystemAdmin;
$enrollmentPeriodOpen = isset($enrollmentPeriodOpen) && (bool) $enrollmentPeriodOpen;
$verifiedRequirementSet = isset($verifiedRequirementSet) && is_array($verifiedRequirementSet) ? $verifiedRequirementSet : [];
$availableCourses = isset($availableCourses) && is_array($availableCourses) ? $availableCourses : [];
$enrollmentBlocks = isset($enrollmentBlocks) && is_array($enrollmentBlocks) ? $enrollmentBlocks : [];
$readyEnrollmentBlocks = array_values(array_filter($enrollmentBlocks, static fn($block) => !empty($block['ready'])));
$unavailableEnrollmentBlocks = array_values(array_filter($enrollmentBlocks, static fn($block) => empty($block['ready'])));
$enrolledCourseIds = isset($enrolledCourseIds) && is_array($enrolledCourseIds) ? $enrolledCourseIds : [];
$studentProfile = isset($studentProfile) && is_array($studentProfile) ? $studentProfile : null;
$enrollmentCount = (int) ($enrollmentCount ?? 0);
$enrollmentLocked = isset($enrollmentLocked) && (bool) $enrollmentLocked;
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
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Tus cursos matriculados</h2><p><?=count($enrolledCourseIds)?> cursos activos</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>CÓDIGO</th><th>MATERIA</th><th>JORNADA</th><th>ESTADO</th></tr></thead><tbody>
        <?php foreach($availableCourses as $course):if(!in_array((int)$course['id'],$enrolledCourseIds,true))continue;?>
<tr data-enrollment-shift-item="enrollment" data-shift="<?=e($course['shift'])?>"><td><?=e($course['code'])?></td><td><?=e($course['name'])?></td><td><?=e(ucfirst($course['shift']))?></td><td><?=e($course['status']==='active'?'Activo':'Inactivo')?></td></tr>
        <?php endforeach;?>
</tbody></table></div></article>
    <?php endif;?>
    <?php if($studentProfile && $enrollmentPeriodOpen):?>
    <?php if($enrollmentLocked):?>
<article class="panel-card welcome-panel enrollment-locked" role="status"><p class="eyebrow">MATRÍCULA CONFIRMADA</p><h2>No puedes cambiar tus cursos</h2><p>Tu matrícula quedó confirmada para este período. No puedes agregar, cambiar ni retirar cursos. El Administrador de Sistema podrá habilitar una nueva inscripción al abrir otro período.</p></article>
    <?php else:?>
<article class="panel-card enrollment-blocks">
    <h2>Matrícula por bloque</h2>
    <p class="form-hint">Se muestra el período pendiente que corresponde a tu avance académico, incluidos los períodos de verano. Solo se puede guardar completo si cumples todos sus requisitos y hay ofertas con cupo en el turno elegido.</p>
    <div class="enrollment-shift-toolbar">
        <span class="enrollment-shift-label">Filtrar por jornada</span>
        <div class="enrollment-shift-filters" role="group" aria-label="Filtrar matrículas por jornada" data-enrollment-shift-filter="enrollment">
            <button type="button" data-shift-filter-value="all" aria-pressed="true">Todas</button>
            <button type="button" data-shift-filter-value="diurno" aria-pressed="false">Diurno</button>
            <button type="button" data-shift-filter-value="nocturno" aria-pressed="false">Nocturno</button>
        </div>
        <small>El filtro solo cambia la vista; conserva las selecciones.</small>
    </div>
    <?php if(!$enrollmentBlocks):?><p class="empty-state">No hay materias pendientes agrupadas en bloques para tu plan.</p>
    <?php elseif(!$readyEnrollmentBlocks):?><p class="empty-state">No hay bloques listos para matricular. Puedes revisar qué requisitos u ofertas faltan abajo.</p><?php endif;?>
    <?php foreach($readyEnrollmentBlocks as $block):?>
    <section class="enrollment-block-card" data-enrollment-shift-item="enrollment" data-shift="<?=e($block['shift'])?>">
        <div class="enrollment-block-heading"><strong><?=e($block['display_label'])?></strong><span><?=e(ucfirst($block['shift']))?></span></div>
        <form method="post" class="enrollment-block-form" data-confirm="¿Confirmas la matrícula de este bloque? Después de confirmar, no podrás agregar, cambiar ni retirar cursos durante este período.">
            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
            <input type="hidden" name="action" value="enrollment_save">
            <input type="hidden" name="return_page" value="enrollments">
            <input type="hidden" name="enrollment_mode" value="block">
            <input type="hidden" name="block_year" value="<?=(int)$block['year_level']?>">
            <input type="hidden" name="block_period" value="<?=e($block['period_label'])?>">
            <input type="hidden" name="block_part" value="<?=(int)$block['part']?>">
            <input type="hidden" name="block_shift" value="<?=e($block['shift'])?>">
            <?php foreach($block['keep_course_ids'] as $courseId):?><input type="hidden" name="course_ids[]" value="<?=(int)$courseId?>"><?php endforeach;?>
            <ul class="enrollment-block-subjects">
                <?php foreach($block['subjects'] as $subject):?>
                <li>
                    <span><strong><?=e($subject['code'])?></strong> · <?=e($subject['name'])?></span>
                    <?php if($subject['completed']):?><span class="status-pill status-active">Completada</span>
                    <?php else:
                        $selectedOffer=null;
                        $selectedOfferLabel='';
                        foreach($subject['offerings'] as $offer)if(in_array((int)$offer['id'],$enrolledCourseIds,true)){$selectedOffer=(int)$offer['id'];$selectedOfferLabel=$offer['code'].' · '.$offer['name'].' · '.ucfirst($offer['shift']);break;}
                    ?>
                        <?php if($selectedOffer!==null):?>
                        <input type="hidden" name="block_course_ids[<?=(int)$subject['id']?>]" value="<?=$selectedOffer?>">
                        <span class="status-pill status-active"><?=e('Matriculada: '.$selectedOfferLabel)?></span>
                        <?php else:?>
                        <select name="block_course_ids[<?=(int)$subject['id']?>]" aria-label="<?=e('Oferta de '.$subject['name'])?>" required>
                            <?php foreach($subject['offerings'] as $offer):?>
                            <option value="<?=(int)$offer['id']?>"><?php echo e($offer['code'].' · '.$offer['name'].' · '.ucfirst($offer['shift']).' · '.$offer['enrolled'].'/'.$offer['capacity'].' cupos');?></option>
                            <?php endforeach;?>
                        </select>
                        <?php endif;?>
                    <?php endif;?>
                </li>
                <?php endforeach;?>
            </ul>
            <button class="button-primary" type="submit">Matricular bloque (<?=$block['course_count']?> materias)</button>
        </form>
    </section>
    <?php endforeach;?>
    <?php if($unavailableEnrollmentBlocks):?>
    <details class="enrollment-block-unavailable-list">
        <summary>Ver bloques aún no disponibles (<?=count($unavailableEnrollmentBlocks)?>)</summary>
        <?php foreach($unavailableEnrollmentBlocks as $block):?>
        <section class="enrollment-block-unavailable-item">
            <div class="enrollment-block-heading"><strong><?=e($block['display_label'])?></strong><span><?=e(ucfirst($block['shift']))?></span></div>
            <ul class="enrollment-block-reasons"><?php foreach($block['reasons'] as $reason):?><li><?=e($reason)?></li><?php endforeach;?></ul>
        </section>
        <?php endforeach;?>
    </details>
    <?php endif;?>
</article>
<article class="panel-card edit-panel">
    <h2>Seleccionar cursos</h2>
    <p class="form-hint">Solo se muestran cursos del período que corresponde a tu avance y con requisitos cumplidos. Las matrículas previas se conservan; puedes añadir hasta seis cursos por período.</p>
    <form method="post" class="form-grid app-form" data-confirm="¿Confirmas esta matrícula? Después de confirmar, no podrás agregar, cambiar ni retirar cursos durante este período.">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="enrollment_save">
        <input type="hidden" name="return_page" value="enrollments">
        <fieldset class="form-field form-field-wide course-checks enrollment-course-list"><legend>Cursos disponibles para tu período</legend>
            <?php foreach($availableCourses as $course):$isCurrent=in_array((int)$course['id'],$enrolledCourseIds,true);$courseDisabled=!$course['can_enroll']&&!$isCurrent;?>
            <label class="enrollment-course-option" data-enrollment-shift-item="enrollment" data-shift="<?=e($course['shift'])?>">
                <input type="checkbox" name="course_ids[]" value="<?=(int)$course['id']?>" <?=$isCurrent?'checked':''?> <?=($isCurrent||$courseDisabled)?'disabled':''?>>
                <?php if($isCurrent):?><input type="hidden" hidden name="course_ids[]" value="<?=(int)$course['id']?>"><?php endif;?>
                <span class="enrollment-course-details">
                    <strong><?=e($course['code'])?> · <?=e($course['name'])?></strong>
                    <span class="enrollment-course-meta"><span class="enrollment-shift-badge"><?=e(ucfirst($course['shift']))?></span><?php if($course['curriculum_code']):?><span>Plan <?=e($course['curriculum_code'])?></span><?php endif;?><span><?=$course['enrolled']?> / <?=$course['capacity']?> cupos</span></span>
                    <?php if($isCurrent):?><small class="enrollment-course-locked-note">Tu matrícula previa se conserva y no se puede retirar.</small><?php endif;?>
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
        <?php if(!$availableCourses):?><p class="empty-state">No hay cursos ofertados para tu período actual con los requisitos cumplidos.</p><?php endif;?>
        <div class="form-actions"><button class="button-primary" type="submit">Guardar matrícula</button></div>
    </form>
</article>
    <?php endif;?>
    <?php endif;?>
<?php endif;?>
