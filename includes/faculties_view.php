<div class="page-heading"><div><p class="eyebrow">ESTRUCTURA ACADÉMICA</p><h1>Facultades</h1><p class="page-subtitle">Facultades y carreras incluidas en el catálogo académico.</p></div></div>
<div class="row g-3 faculty-grid">
<?php foreach(($faculties ?? []) as $faculty):?>
<div class="col-12 lg:col-6"><article class="panel-card faculty-card">
    <div class="faculty-heading"><span class="faculty-code"><?=e($faculty['code'])?></span><div><h2><?=e($faculty['name'])?></h2><p><?=count($faculty['careers'])?> carreras registradas</p></div></div>
    <?php if($faculty['careers']):?>
    <ul class="faculty-career-list"><?php foreach($faculty['careers'] as $career):?>
        <li><div><strong><?=e($career['name'])?></strong><small><?=e($career['code'])?></small></div><span><?=$career['courses']?> cursos · <?=$career['students']?> estudiantes</span></li>
    <?php endforeach;?></ul>
    <?php else:?><p class="faculty-empty">Aún no hay carreras registradas.</p><?php endif;?>
</article></div>
<?php endforeach;?>
</div>
