<?php
$user = isset($user) && is_array($user) ? $user : [];
$role = isset($role) ? (string) $role : (string) ($user['role'] ?? '');
$isSystemAdmin = isset($isSystemAdmin) ? (bool) $isSystemAdmin : ($role === 'system_admin');
$isCoordinator = isset($isCoordinator) ? (bool) $isCoordinator : ($role === 'career_coordinator');
$users = isset($users) && is_array($users) ? $users : [];
$roles = isset($roles) && is_array($roles) ? $roles : [];
$requests = isset($requests) && is_array($requests) ? $requests : [];
$careerRows = isset($careerRows) && is_array($careerRows) ? $careerRows : [];
$roleLabels = isset($roleLabels) && is_array($roleLabels) ? $roleLabels : [];
$editUser = isset($editUser) && is_array($editUser) ? $editUser : null;
$approvedRequest = isset($approvedRequest) && is_array($approvedRequest) ? $approvedRequest : null;
$requestStatusLabels = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'fulfilled' => 'Completada'];
$isEditingUser = $editUser !== null;
$formName = (string) ($editUser['full_name'] ?? $approvedRequest['full_name'] ?? '');
$formEmail = (string) ($editUser['email'] ?? $approvedRequest['email'] ?? '');
$formRole = (string) ($editUser['role_name'] ?? $approvedRequest['requested_role'] ?? '');
$formRoleProfile = (string) ($editUser['access_profile'] ?? $approvedRequest['requested_role'] ?? '');
$formCareer = (int) ($editUser['career_id'] ?? $approvedRequest['career_id'] ?? 0);
$formStudentCode = (string) ($editUser['student_code'] ?? '');
$studentFieldCareer = $formCareer;
$studentFieldYear = (int) ($editUser['student_year_level'] ?? 1);
$studentFieldStatus = (string) ($editUser['student_status'] ?? 'active');
$studentFieldHidden = $formRoleProfile !== 'student';
$directoryRoleOptions = [];
$directoryCareerOptions = [];
$hasUsersWithoutCareer = false;
foreach ($users as $account) {
    $roleName = (string) $account['role_name'];
    $directoryRoleOptions[$roleName] = $roleLabels[$roleName] ?? (string) $account['role_label'];
    $careerId = (int) ($account['career_id'] ?? 0);
    if ($careerId > 0) {
        $directoryCareerOptions[$careerId] = (string) $account['career_name'];
    } else {
        $hasUsersWithoutCareer = true;
    }
}
asort($directoryRoleOptions, SORT_NATURAL | SORT_FLAG_CASE);
asort($directoryCareerOptions, SORT_NATURAL | SORT_FLAG_CASE);
?>
<div class="page-heading"><div><p class="eyebrow">CONTROL DE ACCESO</p><h1>Usuarios y roles</h1><p class="page-subtitle"><?=$isCoordinator?'Solicita nuevas cuentas para tu carrera.':($isSystemAdmin?'Administra cuentas, perfiles de acceso y solicitudes.':'Directorio de usuarios.')?></p></div></div>
<?php if($isCoordinator):?>
<article class="panel-card edit-panel"><h2>Solicitar alta de usuario</h2><form method="post" class="form-grid app-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="user_request_create"><input type="hidden" name="return_page" value="users"><label class="form-field"><span>Nombre completo</span><input name="full_name" maxlength="120" required></label><label class="form-field"><span>Correo</span><input name="email" type="email" maxlength="190" required></label><label class="form-field"><span>Perfil solicitado</span><select name="requested_role" required><option value="student">Estudiante</option><option value="teacher">Docente</option></select></label><label class="form-field"><span>Motivo</span><input name="message" maxlength="500" placeholder="Opcional"></label><div class="form-actions"><button class="button-primary" type="submit">Enviar solicitud</button></div></form></article>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Mis solicitudes</h2><p><?=count($requests)?> solicitudes</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>PERSONA</th><th>PERFIL</th><th>ENVIADA</th><th>ESTADO</th><th>MOTIVO</th></tr></thead><tbody><?php foreach($requests as $request):?><tr><td><strong><?=e($request['full_name'])?></strong><small class="table-subline"><?=e($request['email'])?></small></td><td><?=e($request['requested_role']==='teacher'?'Docente':'Estudiante')?></td><td><?=e($request['created_at'])?></td><td><?=e($requestStatusLabels[$request['status']]??$request['status'])?></td><td><?=e($request['message']?:'—')?></td></tr><?php endforeach;?><?php if(!$requests):?><tr><td colspan="5">Aún no has enviado solicitudes.</td></tr><?php endif;?></tbody></table></div></article>
<?php else:?>
<?php if($isSystemAdmin):?>
<article class="panel-card edit-panel" id="user-form">
    <h2><?=$isEditingUser?'Editar usuario':($approvedRequest?'Completar solicitud aprobada':'Registrar cuenta')?></h2>
    <form method="post" class="form-grid app-form">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="<?=$isEditingUser?'user_update':'user_create'?>">
        <input type="hidden" name="return_page" value="users">
        <input type="hidden" name="user_id" value="<?=(int)($editUser['id']??0)?>">
        <input type="hidden" name="request_id" value="<?=(int)($approvedRequest['id']??0)?>">
        <label class="form-field"><span>Nombre</span><input name="full_name" maxlength="120" value="<?=e($formName)?>" required></label>
        <label class="form-field"><span>Correo</span><input name="email" type="email" maxlength="190" value="<?=e($formEmail)?>" required></label>
        <label class="form-field"><span>Rol</span><select name="role" required><?php foreach($roles as $r):?><option value="<?=e($r['name'])?>" data-access-profile="<?=e($r['access_profile'])?>" <?=$formRole===$r['name']?'selected':''?>><?=e($roleLabels[$r['name']]??$r['label'])?></option><?php endforeach;?></select></label>
        <label class="form-field"><span>Carrera (si aplica)</span><select name="career_id" data-career-select><option value="0" <?=$formCareer===0?'selected':''?>>No aplica</option><?php foreach($careerRows as $career):?><option value="<?=(int)$career['id']?>" <?=$formCareer===(int)$career['id']?'selected':''?>><?=e($career['name'])?></option><?php endforeach;?></select></label>
        <label class="form-field">
            <span><?=$isEditingUser?'Nueva contraseña (opcional)':'Contraseña temporal'?></span>
            <input type="password" name="password" minlength="10" <?=$isEditingUser?'':'required'?> autocomplete="new-password" data-password-policy-input data-password-policy-optional="<?=$isEditingUser?'true':'false'?>">
            <div class="password-policy" data-password-policy <?=$isEditingUser?'hidden':''?>>
                <small class="password-policy-title">Requisitos de contraseña:</small>
                <ul class="password-requirements" aria-live="polite" aria-relevant="text">
                    <li data-password-rule="length" data-valid="false"><span>Al menos 10 caracteres</span><span data-password-rule-status>Falta</span></li>
                    <li data-password-rule="lowercase" data-valid="false"><span>Una letra minúscula</span><span data-password-rule-status>Falta</span></li>
                    <li data-password-rule="uppercase" data-valid="false"><span>Una letra mayúscula</span><span data-password-rule-status>Falta</span></li>
                    <li data-password-rule="number" data-valid="false"><span>Un número</span><span data-password-rule-status>Falta</span></li>
                    <li data-password-rule="symbol" data-valid="false"><span>Un símbolo</span><span data-password-rule-status>Falta</span></li>
                </ul>
            </div>
        </label>
        <label class="form-field"><span>Código de estudiante (automático)</span><input value="<?=e($formStudentCode?:'Se genera al registrar un estudiante')?>" disabled></label>
        <?php require __DIR__ . '/student_profile_fields.php'; ?>
        <div class="form-actions">
            <button class="button-primary" type="submit"><?=$isEditingUser?'Guardar cambios':'Crear cuenta'?></button>
            <?php if($isEditingUser):?><a class="button-secondary" href="index.php?page=users">Cancelar</a><?php endif;?>
        </div>
    </form>
</article>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Solicitudes de alta</h2><p><?=count($requests)?> solicitudes</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>PERSONA</th><th>PERFIL</th><th>CARRERA</th><th>COORDINADOR</th><th>ESTADO</th><th>ACCIONES</th></tr></thead><tbody><?php foreach($requests as $request):?><tr><td><strong><?=e($request['full_name'])?></strong><small class="table-subline"><?=e($request['email'])?><?=!empty($request['message'])?' · '.e($request['message']):''?></small></td><td><?=e($request['requested_role']==='teacher'?'Docente':'Estudiante')?></td><td><?=e($request['career_name'])?></td><td><?=e($request['coordinator_name'])?></td><td><?=e($requestStatusLabels[$request['status']]??$request['status'])?></td><td><?php if($request['status']==='pending'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="user_request_review"><input type="hidden" name="return_page" value="users"><input type="hidden" name="request_id" value="<?=(int)$request['id']?>"><button class="button-secondary button-small" name="decision" value="approved" type="submit">Aprobar</button> <button class="button-secondary button-small" name="decision" value="rejected" type="submit">Rechazar</button></form><?php elseif($request['status']==='approved'):?><a class="row-action" href="index.php?page=users&amp;request=<?=(int)$request['id']?>#user-form">Completar alta</a><?php endif;?></td></tr><?php endforeach;?><?php if(!$requests):?><tr><td colspan="6">No hay solicitudes.</td></tr><?php endif;?></tbody></table></div></article>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Roles del sistema</h2><p><?=count($roles)?> roles · solo consulta y eliminación de roles personalizados vacíos</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>ROL</th><th>PERFIL</th><th>USUARIOS</th><th>ACCIONES</th></tr></thead><tbody><?php foreach($roles as $r):?><tr><td><strong><?=e($roleLabels[$r['name']]??$r['label'])?></strong><small class="table-subline"><?=e($r['name'])?> · <?=e($r['description'])?></small></td><td><?=e($roleLabels[$r['access_profile']]??$r['access_profile'])?></td><td><?=(int)$r['user_count']?></td><td><?php if(!in_array($r['name'],['system_admin','admin','career_coordinator','teacher','student'],true)&&!(int)$r['user_count']):?><form method="post" data-confirm="¿Eliminar este rol?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="role_delete"><input type="hidden" name="return_page" value="users"><input type="hidden" name="role_id" value="<?=(int)$r['id']?>"><button class="row-action danger" type="submit">Eliminar</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></article>
<?php endif;?>
<?php if(in_array($role,['system_admin','admin'],true)):?>
<article class="panel-card catalog-panel">
    <div class="catalog-toolbar">
        <div class="catalog-title">
            <h2>Directorio de usuarios</h2>
            <p><span data-table-filter-count="users"><?=count($users)?></span> de <?=count($users)?> cuentas</p>
        </div>
        <div class="user-directory-filters">
            <label class="table-search"><input type="search" placeholder="Buscar usuario" aria-label="Buscar por nombre o correo" data-table-filter="users"></label>
            <select aria-label="Filtrar por rol" data-table-filter-select="users" data-table-filter-select-field="role">
                <option value="">Todos los roles</option>
                <?php foreach($directoryRoleOptions as $roleName=>$roleLabel):?>
                <option value="<?=e($roleName)?>"><?=e($roleLabel)?></option>
                <?php endforeach;?>
            </select>
            <select aria-label="Filtrar por carrera" data-table-filter-select="users" data-table-filter-select-field="careerId">
                <option value="">Todas las carreras</option>
                <?php if($hasUsersWithoutCareer):?><option value="0">Sin carrera</option><?php endif;?>
                <?php foreach($directoryCareerOptions as $careerId=>$careerName):?>
                <option value="<?=(int)$careerId?>"><?=e($careerName)?></option>
                <?php endforeach;?>
            </select>
            <select aria-label="Filtrar por estado" data-table-filter-select="users" data-table-filter-select-field="status">
                <option value="">Todos los estados</option>
                <option value="active">Activos</option>
                <option value="inactive">Inactivos</option>
            </select>
        </div>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>USUARIO</th><th>ROL</th><th>CARRERA</th><th>ESTADO</th><?php if($isSystemAdmin):?><th>ACCIONES</th><?php endif;?></tr></thead>
            <tbody>
                <?php foreach($users as $account):?>
                <tr data-search-row="users" data-role="<?=e($account['role_name'])?>" data-career-id="<?=(int)($account['career_id']??0)?>" data-status="<?=e($account['status'])?>">
                    <td><strong><?=e($account['full_name'])?></strong><small class="table-subline"><?=e($account['email'])?></small></td>
                    <td><?=e($roleLabels[$account['role_name']]??$account['role_label'])?></td>
                    <td><?=e($account['career_name']?:'—')?></td>
                    <td><?=e($account['status'])?></td>
                    <?php if($isSystemAdmin):?>
                    <td>
                        <?php if((int)$account['id']!==(int)$user['id']):?>
                        <a class="row-action" href="index.php?page=users&amp;edit=<?=(int)$account['id']?>#user-form">Editar</a>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="user_status"><input type="hidden" name="return_page" value="users"><input type="hidden" name="user_id" value="<?=(int)$account['id']?>"><button class="button-secondary button-small" type="submit"><?=$account['status']==='active'?'Desactivar':'Activar'?></button></form>
                        <form method="post" data-confirm="¿Eliminar esta cuenta? Los datos académicos se conservarán."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="user_delete"><input type="hidden" name="return_page" value="users"><input type="hidden" name="user_id" value="<?=(int)$account['id']?>"><button class="row-action danger" type="submit">Eliminar</button></form>
                        <?php endif;?>
                    </td>
                    <?php endif;?>
                </tr>
                <?php endforeach;?>
                <tr data-table-filter-empty="users" hidden><td colspan="<?=$isSystemAdmin?5:4?>">No hay usuarios que coincidan con los filtros.</td></tr>
            </tbody>
        </table>
    </div>
</article>
<?php endif;?>
<?php endif;?>
