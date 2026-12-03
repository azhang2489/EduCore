<?php
declare(strict_types=1);

/** @return array{id: int, student_code: string} */
function create_student_profile_record(PDO $pdo, ?int $userId, int $careerId, string $name, ?string $email, int $yearLevel, string $status = 'active'): array
{
    $temporaryCode = 'TMP-' . bin2hex(random_bytes(12));
    $insert = $pdo->prepare('INSERT INTO students (user_id,career_id,full_name,email,student_code,year_level,status) VALUES (:user,:career,:name,:email,:code,:year,:status)');
    $insert->execute([
        'user' => $userId,
        'career' => $careerId,
        'name' => $name,
        'email' => $email,
        'code' => $temporaryCode,
        'year' => $yearLevel,
        'status' => $status,
    ]);

    $studentId = (int) $pdo->lastInsertId();
    if ($studentId < 1) {
        throw new RuntimeException('No se pudo generar el identificador del estudiante.');
    }

    $baseCode = 'EST-' . str_pad((string) $studentId, 8, '0', STR_PAD_LEFT);
    $studentCode = $baseCode;
    $existingCode = $pdo->prepare('SELECT id FROM students WHERE student_code = :code AND id <> :id');
    do {
        $existingCode->execute(['code' => $studentCode, 'id' => $studentId]);
        if (!$existingCode->fetchColumn()) {
            break;
        }
        $studentCode = $baseCode . '-' . strtoupper(bin2hex(random_bytes(3)));
    } while (true);

    $pdo->prepare('UPDATE students SET student_code = :code WHERE id = :id')
        ->execute(['code' => $studentCode, 'id' => $studentId]);

    return ['id' => $studentId, 'student_code' => $studentCode];
}

function create_student_user_account(PDO $pdo, int $careerId, string $name, string $email, string $password): int
{
    if (!password_is_strong($password)) {
        throw new RuntimeException('La contraseña debe tener al menos 10 caracteres e incluir mayúscula, minúscula, número y símbolo.');
    }

    $roleQuery = $pdo->prepare("SELECT id FROM roles WHERE name = 'student' AND access_profile = 'student'");
    $roleQuery->execute();
    $roleId = (int) $roleQuery->fetchColumn();
    if ($roleId < 1) {
        throw new RuntimeException('No se encontró el rol base de estudiante.');
    }

    $insert = $pdo->prepare('INSERT INTO users (role_id,career_id,full_name,email,password_hash) VALUES (:role,:career,:name,:email,:hash)');
    $insert->execute([
        'role' => $roleId,
        'career' => $careerId,
        'name' => $name,
        'email' => $email,
        'hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    return (int) $pdo->lastInsertId();
}

function posted_student_subject_ids(string $field): array
{
    if (($_POST[$field . '_submitted'] ?? null) !== '1') {
        throw new RuntimeException('No se recibieron los datos curriculares del estudiante.');
    }

    $values = $_POST[$field] ?? [];
    if (!is_array($values)) {
        return [];
    }

    $ids = [];
    foreach ($values as $value) {
        if (!is_scalar($value)) {
            continue;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if (is_int($id) && $id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function student_initial_requirement_verification_ids(PDO $pdo, int $careerId, array $verifiedRequirementIds): array
{
    $query = $pdo->prepare("SELECT id FROM curriculum_subjects WHERE career_id = :career AND UPPER(external_requirement) LIKE '%PRE-UNIVERSITARIO%'");
    $query->execute(['career' => $careerId]);
    $preuniversityRequirementIds = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));

    return array_values(array_unique(array_merge($verifiedRequirementIds, $preuniversityRequirementIds)));
}

function save_student_curriculum_history(PDO $pdo, int $studentId, int $careerId, int $actorId, array $completedSubjectIds, array $verifiedRequirementIds): void
{
    if ($completedSubjectIds) {
        $marks = implode(',', array_fill(0, count($completedSubjectIds), '?'));
        $check = $pdo->prepare("SELECT id FROM curriculum_subjects WHERE career_id = ? AND id IN ($marks)");
        $check->execute(array_merge([$careerId], $completedSubjectIds));
        if (count($check->fetchAll(PDO::FETCH_COLUMN)) !== count($completedSubjectIds)) {
            throw new RuntimeException('Las materias completadas deben pertenecer a la carrera del estudiante.');
        }
    }

    $deleteCompletedSql = 'DELETE completed_row FROM student_completed_subjects completed_row
        JOIN curriculum_subjects subject ON subject.id = completed_row.subject_id
        WHERE completed_row.student_id = ? AND subject.career_id = ?';
    $deleteCompletedParams = [$studentId, $careerId];
    if ($completedSubjectIds) {
        $deleteCompletedSql .= ' AND completed_row.subject_id NOT IN (' . implode(',', array_fill(0, count($completedSubjectIds), '?')) . ')';
        $deleteCompletedParams = array_merge($deleteCompletedParams, $completedSubjectIds);
    }
    $pdo->prepare($deleteCompletedSql)->execute($deleteCompletedParams);

    if ($verifiedRequirementIds) {
        $marks = implode(',', array_fill(0, count($verifiedRequirementIds), '?'));
        $check = $pdo->prepare("SELECT id FROM curriculum_subjects WHERE career_id = ? AND external_requirement IS NOT NULL AND id IN ($marks)");
        $check->execute(array_merge([$careerId], $verifiedRequirementIds));
        if (count($check->fetchAll(PDO::FETCH_COLUMN)) !== count($verifiedRequirementIds)) {
            throw new RuntimeException('Los requisitos externos deben pertenecer a la carrera del estudiante.');
        }
    }

    $deleteVerifiedSql = 'DELETE verified_row FROM student_requirement_verifications verified_row
        JOIN curriculum_subjects subject ON subject.id = verified_row.subject_id
        WHERE verified_row.student_id = ? AND subject.career_id = ? AND subject.external_requirement IS NOT NULL';
    $deleteVerifiedParams = [$studentId, $careerId];
    if ($verifiedRequirementIds) {
        $deleteVerifiedSql .= ' AND verified_row.subject_id NOT IN (' . implode(',', array_fill(0, count($verifiedRequirementIds), '?')) . ')';
        $deleteVerifiedParams = array_merge($deleteVerifiedParams, $verifiedRequirementIds);
    }
    $pdo->prepare($deleteVerifiedSql)->execute($deleteVerifiedParams);

    $insertCompleted = $pdo->prepare('INSERT IGNORE INTO student_completed_subjects (student_id,subject_id,recorded_by) VALUES (:student,:subject,:actor)');
    foreach ($completedSubjectIds as $subjectId) {
        $insertCompleted->execute(['student' => $studentId, 'subject' => $subjectId, 'actor' => $actorId]);
    }

    $insertVerified = $pdo->prepare('INSERT IGNORE INTO student_requirement_verifications (student_id,subject_id,verified_by) VALUES (:student,:subject,:actor)');
    foreach ($verifiedRequirementIds as $subjectId) {
        $insertVerified->execute(['student' => $studentId, 'subject' => $subjectId, 'actor' => $actorId]);
    }
}

function handle_user_management_action(PDO $pdo, int $actorId, int $careerId, string $action): never
{
    if ($action === 'user_request_create') {
        require_roles(['career_coordinator']);
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $requestedRole = (string) ($_POST['requested_role'] ?? '');
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !in_array($requestedRole, ['teacher', 'student'], true) || mb_strlen($message) > 500) {
            throw new RuntimeException('Verifica los datos de la solicitud.');
        }
        $careerQuery = $pdo->prepare("SELECT id FROM careers WHERE id = :id AND status = 'active'");
        $careerQuery->execute(['id' => $careerId]);
        if (!$careerQuery->fetch()) {
            throw new RuntimeException('Tu cuenta no tiene una carrera activa asignada.');
        }
        $query = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $query->execute(['email' => $email]);
        if ($query->fetch()) {
            throw new RuntimeException('Ya existe una cuenta con ese correo.');
        }
        $query = $pdo->prepare("SELECT id FROM user_requests WHERE email = :email AND status IN ('pending','approved')");
        $query->execute(['email' => $email]);
        if ($query->fetch()) {
            throw new RuntimeException('Ya hay una solicitud abierta para ese correo.');
        }
        $insert = $pdo->prepare('INSERT INTO user_requests (coordinator_id,career_id,full_name,email,requested_role,message) VALUES (:coordinator,:career,:name,:email,:role,:message)');
        $insert->execute(['coordinator' => $actorId, 'career' => $careerId, 'name' => $name, 'email' => $email, 'role' => $requestedRole, 'message' => $message ?: null]);
        $id = (int) $pdo->lastInsertId();
        audit_log($pdo, $actorId, 'request', 'user', $id, $requestedRole);
        flash('success', 'Solicitud enviada al Administrador de Sistema.');
        redirect_to('users');
    }

    if ($action === 'user_request_review') {
        require_roles(['system_admin']);
        $id = (int) ($_POST['request_id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Decisión de solicitud no válida.');
        }
        $update = $pdo->prepare("UPDATE user_requests SET status = :status, reviewed_by = :actor, reviewed_at = NOW() WHERE id = :id AND status = 'pending'");
        $update->execute(['status' => $decision, 'actor' => $actorId, 'id' => $id]);
        if (!$update->rowCount()) {
            throw new RuntimeException('La solicitud ya fue atendida o no existe.');
        }
        audit_log($pdo, $actorId, $decision, 'user_request', $id);
        flash('success', $decision === 'approved' ? 'Solicitud aprobada; completa el registro desde la bandeja.' : 'Solicitud rechazada.');
        redirect_to('users');
    }

    if ($action === 'user_create' || $action === 'user_update') {
        require_roles(['system_admin']);
        $id = (int) ($_POST['user_id'] ?? 0);
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $newRole = (string) ($_POST['role'] ?? '');
        $career = (int) ($_POST['career_id'] ?? 0);
        $studentYearLevel = (int) ($_POST['year_level'] ?? 1);
        $studentStatus = (string) ($_POST['student_status'] ?? 'active');
        $completedSubjectIds = posted_student_subject_ids('completed_subject_ids');
        $verifiedRequirementIds = posted_student_subject_ids('verified_requirement_ids');
        $query = $pdo->prepare('SELECT id, access_profile FROM roles WHERE name = :name');
        $query->execute(['name' => $newRole]);
        $role = $query->fetch();
        $profile = (string) ($role['access_profile'] ?? '');
        $needsCareer = in_array($profile, ['career_coordinator', 'teacher', 'student'], true);

        if ($name === '' || mb_strlen($name) > 120 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !$role || ($action === 'user_create' && !password_is_strong($password))
            || ($action === 'user_update' && $password !== '' && !password_is_strong($password))
            || ($needsCareer && $career < 1)
            || ($profile === 'student' && ($studentYearLevel < 1 || $studentYearLevel > 5 || !in_array($studentStatus, ['active', 'inactive', 'graduated'], true)))) {
            throw new RuntimeException('Verifica los datos, rol, carrera y política de contraseña.');
        }
        if ($needsCareer) {
            $query = $pdo->prepare("SELECT id FROM careers WHERE id = :id AND status = 'active'");
            $query->execute(['id' => $career]);
            if (!$query->fetch()) {
                throw new RuntimeException('Selecciona una carrera activa.');
            }
        }

        $pdo->beginTransaction();
        if ($action === 'user_create') {
            if ($requestId) {
                $query = $pdo->prepare("SELECT email, requested_role, career_id FROM user_requests WHERE id = :id AND status = 'approved'");
                $query->execute(['id' => $requestId]);
                $request = $query->fetch();
                if (!$request || $request['email'] !== $email || $request['requested_role'] !== $profile || (int) $request['career_id'] !== $career) {
                    throw new RuntimeException('La cuenta no coincide con la solicitud aprobada.');
                }
            }
            $insert = $pdo->prepare('INSERT INTO users (role_id,career_id,full_name,email,password_hash) VALUES (:role,:career,:name,:email,:hash)');
            $insert->execute(['role' => $role['id'], 'career' => $needsCareer ? $career : null, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
            $id = (int) $pdo->lastInsertId();
            if ($profile === 'student') {
                $student = create_student_profile_record($pdo, $id, $career, $name, $email, $studentYearLevel, $studentStatus);
                $verifiedRequirementIds = student_initial_requirement_verification_ids($pdo, $career, $verifiedRequirementIds);
                save_student_curriculum_history($pdo, $student['id'], $career, $actorId, $completedSubjectIds, $verifiedRequirementIds);
            }
            if ($requestId) {
                $pdo->prepare("UPDATE user_requests SET status = 'fulfilled', reviewed_by = :actor, reviewed_at = NOW() WHERE id = :id AND status = 'approved'")->execute(['actor' => $actorId, 'id' => $requestId]);
            }
        } else {
            $query = $pdo->prepare('SELECT u.id, u.status, r.access_profile FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
            $query->execute(['id' => $id]);
            $oldUser = $query->fetch();
            if (!$oldUser || ($id === $actorId && $profile !== 'system_admin')) {
                throw new RuntimeException('No puedes quitarte los permisos de Administrador de Sistema.');
            }
            if ($oldUser['status'] === 'active' && $oldUser['access_profile'] === 'system_admin' && $profile !== 'system_admin') {
                $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND r.access_profile = 'system_admin'")->fetchColumn();
                if ($activeAdmins <= 1) {
                    throw new RuntimeException('Debe permanecer al menos un Administrador de Sistema activo.');
                }
            }
            $params = ['role' => $role['id'], 'career' => $needsCareer ? $career : null, 'name' => $name, 'email' => $email, 'id' => $id];
            $sql = 'UPDATE users SET role_id = :role, career_id = :career, full_name = :name, email = :email';
            if ($password !== '') {
                $sql .= ', password_hash = :hash';
                $params['hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $pdo->prepare($sql . ' WHERE id = :id')->execute($params);
            $query = $pdo->prepare('SELECT id FROM students WHERE user_id = :id');
            $query->execute(['id' => $id]);
            $studentId = $query->fetchColumn();
            if ($profile === 'student') {
                if ($studentId) {
                    $pdo->prepare('UPDATE students SET career_id = :career, full_name = :name, email = :email, year_level = :year, status = :status WHERE id = :id')
                        ->execute(['career' => $career, 'name' => $name, 'email' => $email, 'year' => $studentYearLevel, 'status' => $studentStatus, 'id' => $studentId]);
                } else {
                    $student = create_student_profile_record($pdo, $id, $career, $name, $email, $studentYearLevel, $studentStatus);
                    $studentId = $student['id'];
                    $verifiedRequirementIds = student_initial_requirement_verification_ids($pdo, $career, $verifiedRequirementIds);
                }
                save_student_curriculum_history($pdo, (int) $studentId, $career, $actorId, $completedSubjectIds, $verifiedRequirementIds);
            } elseif ($studentId) {
                $pdo->prepare('UPDATE students SET user_id = NULL WHERE id = :id')->execute(['id' => $studentId]);
            }
        }
        $pdo->commit();
        audit_log($pdo, $actorId, $action === 'user_create' ? 'create' : 'update', 'user', $id, $newRole);
        flash('success', $action === 'user_create' ? 'Usuario registrado.' : 'Usuario actualizado.');
        redirect_to('users');
    }

    if ($action === 'user_status' || $action === 'user_delete') {
        require_roles(['system_admin']);
        $id = (int) ($_POST['user_id'] ?? 0);
        if ($id === $actorId) {
            throw new RuntimeException('No puedes desactivar ni eliminar tu propia cuenta.');
        }
        $query = $pdo->prepare('SELECT u.status, r.access_profile FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
        $query->execute(['id' => $id]);
        $target = $query->fetch();
        if (!$target) {
            throw new RuntimeException('Usuario no encontrado.');
        }
        if ($target['status'] === 'active' && $target['access_profile'] === 'system_admin') {
            $count = (int) $pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND r.access_profile = 'system_admin'")->fetchColumn();
            if ($count <= 1) {
                throw new RuntimeException('Debe permanecer al menos un Administrador de Sistema activo.');
            }
        }
        if ($action === 'user_status') {
            $pdo->prepare("UPDATE users SET status = IF(status = 'active', 'inactive', 'active') WHERE id = :id")->execute(['id' => $id]);
            audit_log($pdo, $actorId, 'toggle_status', 'user', $id);
            flash('success', 'Estado actualizado.');
        } else {
            $query = $pdo->prepare('SELECT COUNT(*) FROM courses WHERE teacher_id = :id');
            $query->execute(['id' => $id]);
            if ((int) $query->fetchColumn() > 0) {
                throw new RuntimeException('Reasigna los cursos del docente antes de eliminar su cuenta.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE students SET user_id = NULL WHERE user_id = :id')->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
            $pdo->commit();
            audit_log($pdo, $actorId, 'delete', 'user', $id);
            flash('success', 'Usuario eliminado; los datos académicos del estudiante se conservaron.');
        }
        redirect_to('users');
    }

    if (str_starts_with($action, 'role_')) {
        require_roles(['system_admin']);
        if ($action !== 'role_delete') {
            throw new RuntimeException('La creación y modificación de roles está deshabilitada.');
        }
        $id = (int) ($_POST['role_id'] ?? 0);
        $query = $pdo->prepare('SELECT name FROM roles WHERE id = :id');
        $query->execute(['id' => $id]);
        $roleName = $query->fetchColumn();
        if (!$roleName || in_array($roleName, ['system_admin','admin','career_coordinator','teacher','student'], true)) {
            throw new RuntimeException('Los roles base del sistema no se pueden eliminar.');
        }
        $query = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role_id = :id');
        $query->execute(['id' => $id]);
        if ((int) $query->fetchColumn() > 0) {
            throw new RuntimeException('Reasigna los usuarios de este rol antes de eliminarlo.');
        }
        $pdo->prepare('DELETE FROM roles WHERE id = :id')->execute(['id' => $id]);
        audit_log($pdo, $actorId, 'delete', 'role', $id, (string) $roleName);
        flash('success', 'Rol eliminado.');
        redirect_to('users');
    }

    throw new RuntimeException('Acción de usuarios no reconocida.');
}
