<?php
$grades = isset($grades) && is_array($grades) ? $grades : [];
$gradeGrid = isset($gradeGrid) && is_array($gradeGrid) ? $gradeGrid : [];
$selectedGradeCourseId = (int) ($selectedGradeCourseId ?? 0);
$assessmentCount = array_sum(array_map(static fn($course) => count($course['assessments']), $gradeGrid));
?>
<div class="page-heading">
    <div>
        <p class="eyebrow">SEGUIMIENTO ACADÉMICO</p>
        <h1>Calificaciones</h1>
        <p class="page-subtitle">Selecciona una materia para consultar y actualizar las notas de sus estudiantes.</p>
    </div>
    <span class="role-badge"><?=$assessmentCount?> evaluaciones</span>
</div>
<div class="grades-toolbar">
    <label class="table-search">
        <span aria-hidden="true">⌕</span>
        <input type="search" placeholder="Buscar estudiante" data-table-filter="grades" aria-label="Buscar estudiante">
    </label>
    <label class="grade-course-filter">
        <span>Materia</span>
        <select data-grade-course-filter aria-label="Seleccionar materia">
            <?php foreach($gradeGrid as $course):?>
            <option value="<?=(int)$course['id']?>" <?=(int)$course['id']===$selectedGradeCourseId?'selected':''?>><?=e($course['label'])?></option>
            <?php endforeach;?>
        </select>
    </label>
    <span class="grades-scale">Escala de 0 a 100</span>
</div>
<?php if(!$gradeGrid):?>
<article class="panel-card empty-state">No hay calificaciones para este perfil.</article>
<?php else:?>
<div class="grade-grid-list">
    <?php foreach($gradeGrid as $course):$isSelected=(int)$course['id']===$selectedGradeCourseId;?>
    <article class="panel-card grade-grid-panel" data-grade-course-panel="<?=(int)$course['id']?>" <?=$isSelected?'':'hidden'?>>
        <div class="grade-grid-heading">
            <strong><?=e($course['label'])?></strong>
            <span><?=count($course['students'])?> estudiantes</span>
        </div>
        <div class="grade-assessment-management">
            <form method="post" class="grade-assessment-create-form">
                <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                <input type="hidden" name="action" value="grade_assessment_create">
                <input type="hidden" name="return_page" value="grades">
                <input type="hidden" name="course_id" value="<?=(int)$course['id']?>">
                <label><span>Agregar evaluación</span><input type="text" name="assessment_name" maxlength="80" placeholder="Ej. Parcial 2" required></label>
                <button class="button-primary button-small" type="submit">Agregar</button>
            </form>
            <details class="grade-assessment-manager">
                <summary>Renombrar o eliminar evaluaciones</summary>
                <div class="grade-assessment-manager-list">
                    <?php foreach($course['assessments'] as $assessmentName=>$unused):?>
                    <div class="grade-assessment-manager-item">
                        <form method="post" class="grade-assessment-rename-form">
                            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                            <input type="hidden" name="action" value="grade_assessment_rename">
                            <input type="hidden" name="return_page" value="grades">
                            <input type="hidden" name="course_id" value="<?=(int)$course['id']?>">
                            <input type="hidden" name="old_name" value="<?=e($assessmentName)?>">
                            <label><span>Nombre de evaluación</span><input type="text" name="new_name" value="<?=e($assessmentName)?>" maxlength="80" required></label>
                            <button class="button-secondary button-small" type="submit">Renombrar</button>
                        </form>
                        <form method="post" class="grade-assessment-delete-form" data-confirm="¿Eliminar esta evaluación y todas sus notas de la materia?">
                            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                            <input type="hidden" name="action" value="grade_assessment_delete">
                            <input type="hidden" name="return_page" value="grades">
                            <input type="hidden" name="course_id" value="<?=(int)$course['id']?>">
                            <input type="hidden" name="assessment_name" value="<?=e($assessmentName)?>">
                            <button class="row-action danger" type="submit">Eliminar</button>
                        </form>
                    </div>
                    <?php endforeach;?>
                </div>
            </details>
        </div>
        <div class="table-responsive">
            <table class="data-table grade-grid-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Estudiante</th>
                        <?php foreach($course['assessments'] as $assessmentName=>$unused):?>
                        <th><?=e($assessmentName)?></th>
                        <?php endforeach;?>
                        <th>Promedio</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rowNumber=0;foreach($course['students'] as $student):$rowNumber++;$scores=array_values(array_filter(array_map(static fn($grade)=>$grade['score']===null?null:(float)$grade['score'],$student['grades']),static fn($score)=>$score!==null));$average=$scores?array_sum($scores)/count($scores):null;?>
                    <tr data-search-row="grades">
                        <td><?=$rowNumber?></td>
                        <td><strong><?=e($student['name'])?></strong><small class="table-subline"><?=e($student['code'])?></small></td>
                        <?php foreach($course['assessments'] as $assessmentName=>$unused):$grade=$student['grades'][$assessmentName]??null;?>
                        <td>
                            <?php if($grade):?>
                            <form method="post" class="grade-cell-form">
                                <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                                <input type="hidden" name="action" value="grade_save">
                                <input type="hidden" name="return_page" value="grades">
                                <input type="hidden" name="return_course" value="<?=(int)$course['id']?>">
                                <input type="hidden" name="grade_id" value="<?=(int)$grade['grade_id']?>">
                                <input type="number" name="score" min="0" max="100" step="0.01" value="<?=$grade['score']===null?'':e($grade['score'])?>" placeholder="Pendiente" aria-label="<?=e($assessmentName.' de '.$student['name'])?>">
                                <button class="button-primary button-small" type="submit" aria-label="<?=e('Guardar '.$assessmentName.' de '.$student['name'])?>">Guardar</button>
                            </form>
                            <?php else:?>—<?php endif;?>
                        </td>
                        <?php endforeach;?>
                        <td><?= $average===null?'—':e(number_format($average,2))?></td>
                    </tr>
                    <?php endforeach;?>
                </tbody>
            </table>
        </div>
    </article>
    <?php endforeach;?>
</div>
<?php endif;?>
