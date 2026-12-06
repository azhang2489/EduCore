<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/user_management.php';
require_once __DIR__ . '/includes/enrollment_helpers.php';

$pdo = null;
$user = null;
$databaseError = false;
try { $pdo = db(); $user = current_user(); }
catch (Throwable $exception) { error_log('EduCore database initialization: ' . $exception->getMessage()); $databaseError = true; }

$roleLabels = ['system_admin' => 'Administrador de Sistema', 'admin' => 'Secretaria', 'career_coordinator' => 'Coordinador de Carrera', 'teacher' => 'Docente', 'student' => 'Estudiante'];
$pagesByRole = [
    'system_admin' => ['dashboard','faculties','courses','students','enrollments','schedule','grades','users'],
    'admin' => ['dashboard','faculties','courses','students','enrollments','schedule','grades','users'],
    'career_coordinator' => ['dashboard','courses','students','enrollments','schedule','grades'],
    'teacher' => ['dashboard','courses','schedule','grades'],
    'student' => ['dashboard','courses','enrollments','schedule','grades'],
];
$titles = ['dashboard'=>'Resumen','faculties'=>'Facultades','courses'=>'Cursos','students'=>'Estudiantes','enrollments'=>'Matrículas','schedule'=>'Mi horario','grades'=>'Calificaciones','users'=>'Usuarios y roles'];
$role = $user['role'] ?? '';
$isSystemAdmin = $role === 'system_admin';
$isCoordinator = $role === 'career_coordinator';
$isTeacher = $role === 'teacher';
$enrollmentPeriodOpen = false;
$enrollmentPeriodNumber = 0;
$enrollmentLocked = false;
$allowed = $pagesByRole[$role] ?? [];
$page = (string)($_GET['page'] ?? 'dashboard');
if (!in_array($page, $allowed, true)) $page = 'dashboard';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $pdo instanceof PDO) {
    $returnPage = (string)($_POST['return_page'] ?? 'dashboard');
    if (!in_array($returnPage, $allowed, true)) $returnPage = 'dashboard';
    try {
        verify_csrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'login') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
            if (strlen($email) > 190 || strlen($password) > 4096) { flash('error','Correo o contraseña incorrectos.'); header('Location: index.php'); exit; }
            $maxLoginAttempts = 5;
            $attempt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE (email=:email OR ip_address=:ip) AND attempted_at >= NOW() - INTERVAL 15 MINUTE');
            $attempt->execute(['email'=>$email,'ip'=>$ip]);
            $attemptCount = (int)$attempt->fetchColumn();
            if ($attemptCount >= $maxLoginAttempts) { flash('error','No te quedan intentos. Espera 15 minutos antes de volver a intentar.'); header('Location: index.php'); exit; }
            $query = $pdo->prepare('SELECT id,password_hash,status FROM users WHERE email=:email LIMIT 1');
            $query->execute(['email'=>$email]); $account = $query->fetch();
            if (!$account || $account['status'] !== 'active' || !password_verify($password, $account['password_hash'])) {
                $pdo->prepare('INSERT INTO login_attempts (email,ip_address) VALUES (:email,:ip)')->execute(['email'=>$email ?: 'unknown','ip'=>$ip]);
                $attempt->execute(['email'=>$email,'ip'=>$ip]);
                $remainingAttempts = max(0, $maxLoginAttempts - (int)$attempt->fetchColumn());
                $attemptLabel = $remainingAttempts === 1 ? 'intento' : 'intentos';
                $message = $remainingAttempts > 0
                    ? "Correo o contraseña incorrectos. Te quedan {$remainingAttempts} {$attemptLabel}."
                    : 'Correo o contraseña incorrectos. No te quedan intentos; espera 15 minutos.';
                flash('error',$message); header('Location: index.php'); exit;
            }
            $pdo->prepare('DELETE FROM login_attempts WHERE email=:email')->execute(['email'=>$email]);
            session_regenerate_id(true); $_SESSION['user_id']=(int)$account['id']; unset($_SESSION['csrf_token']); csrf_token();
            audit_log($pdo,(int)$account['id'],'login','session',(int)$account['id']); flash('success','Bienvenido a EduCore.'); header('Location: index.php'); exit;
        }
        if ($action === 'logout') {
            $id=(int)($_SESSION['user_id']??0); if($id) audit_log($pdo,$id,'logout','session',$id);
            $_SESSION=[]; if(ini_get('session.use_cookies')) { $cookie=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cookie['path'],'',$cookie['secure'],$cookie['httponly']); }
            session_regenerate_id(true); session_destroy(); session_start(); flash('success','Sesión cerrada correctamente.'); header('Location: index.php'); exit;
        }
        $actor=require_login(); $actorId=(int)$actor['id']; $careerId=(int)($actor['career_id']??0); $actorRole=$actor['role'];
        if ($action === 'enrollment_period_toggle') {
            require_roles(['system_admin']);
            $isOpenValue = (string) ($_POST['is_open'] ?? '');
            if (!in_array($isOpenValue, ['0', '1'], true)) throw new RuntimeException('Estado de período de matrícula inválido.');
            $pdo->beginTransaction();
            $setting = $pdo->query('SELECT is_open FROM enrollment_period_settings WHERE id=1 FOR UPDATE')->fetch();
            if (!$setting) throw new RuntimeException('No se encontró la configuración del período de matrícula.');
            if ((int)$setting['is_open'] === (int)$isOpenValue) throw new RuntimeException('El período ya tiene ese estado.');
            if ($isOpenValue === '1') {
                $pdo->prepare('UPDATE enrollment_period_settings SET is_open=1,period_number=period_number+1,updated_by=:actor WHERE id=1')->execute(['actor'=>$actorId]);
            } else {
                $pdo->prepare('UPDATE enrollment_period_settings SET is_open=0,updated_by=:actor WHERE id=1')->execute(['actor'=>$actorId]);
            }
            $pdo->commit();
            audit_log($pdo,$actorId,$isOpenValue === '1' ? 'open_enrollment_period' : 'close_enrollment_period','enrollment_period',1);
            flash('success',$isOpenValue === '1' ? 'El período de matrícula está abierto.' : 'El período de matrícula está cerrado.');
            header('Location: index.php?page=enrollments'); exit;
        }
        if ($action === 'enrollment_save') {
            require_roles(['student']);
            $enrollmentModeValue=$_POST['enrollment_mode']??'manual';$enrollmentMode=is_string($enrollmentModeValue)?$enrollmentModeValue:'';
            if(!in_array($enrollmentMode,['manual','block'],true))throw new RuntimeException('Modo de matrícula inválido.');
            $normalizeCourseIds=static function($values){$ids=[];foreach((array)$values as $value){if(!is_scalar($value))continue;$id=filter_var($value,FILTER_VALIDATE_INT);if(is_int($id)&&$id>0)$ids[]=$id;}return array_values(array_unique($ids));};
            $blockCourseIds=$normalizeCourseIds($_POST['block_course_ids']??[]);
            $courseIds=array_values(array_unique(array_merge($normalizeCourseIds($_POST['course_ids']??[]),$blockCourseIds)));
            sort($courseIds,SORT_NUMERIC);
            $pdo->beginTransaction();
            $periodQuery=$pdo->query('SELECT is_open,period_number FROM enrollment_period_settings WHERE id=1 FOR UPDATE');
            $periodSetting=$periodQuery->fetch();
            if(!$periodSetting) throw new RuntimeException('No se encontró la configuración del período de matrícula.');
            if(!(bool)$periodSetting['is_open']) throw new RuntimeException('El período de matrícula está cerrado.');
            $periodNumber=(int)$periodSetting['period_number'];
            $studentQuery=$pdo->prepare("SELECT s.id,s.career_id,s.year_level,c.code career_code FROM students s JOIN careers c ON c.id=s.career_id WHERE s.user_id=:user AND s.status='active' FOR UPDATE");
            $studentQuery->execute(['user'=>$actorId]);$student=$studentQuery->fetch();
            if(!$student) throw new RuntimeException('No tienes un perfil de estudiante activo para matricularte.');
            $studentId=(int)$student['id'];$career=(int)$student['career_id'];$careerCode=(string)$student['career_code'];$year=(int)$student['year_level'];
            $periodLock=$pdo->prepare('SELECT 1 FROM student_enrollment_periods WHERE student_id=:student AND period_number=:period');
            $periodLock->execute(['student'=>$studentId,'period'=>$periodNumber]);
            if($periodLock->fetchColumn()) throw new RuntimeException('Ya confirmaste tu matrícula para este período y no puedes cambiarla.');
            $q=$pdo->prepare("SELECT course_id FROM enrollments WHERE student_id=:student AND status='enrolled' FOR UPDATE");$q->execute(['student'=>$studentId]);$currentCourseIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            $courseIds=array_values(array_unique(array_merge($currentCourseIds,$courseIds)));
            sort($courseIds,SORT_NUMERIC);
            if(!$courseIds) throw new RuntimeException('Selecciona al menos un curso para confirmar tu matrícula.');
            $newCourseIds=array_values(array_diff($courseIds,$currentCourseIds));
            if(count($newCourseIds)>6) throw new RuntimeException('Puedes matricular hasta seis cursos nuevos por período.');
            $q=$pdo->prepare('SELECT subject_id FROM student_completed_subjects WHERE student_id=:student');$q->execute(['student'=>$studentId]);$completedSubjectSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
            $q=$pdo->prepare('SELECT subject_id FROM student_requirement_verifications WHERE student_id=:student');$q->execute(['student'=>$studentId]);$verifiedRequirementSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
            $q=$pdo->prepare('SELECT id,subject_number,year_level,period_label FROM curriculum_subjects WHERE career_id=:career ORDER BY year_level,subject_number');$q->execute(['career'=>$career]);$periodSubjects=$q->fetchAll();
            $periodGroups=student_enrollment_period_groups($periodSubjects,$careerCode);
            $currentPeriod=current_student_enrollment_period($periodGroups,$year,$completedSubjectSet);
            $currentPeriodSubjectSet=array_fill_keys(array_map(static fn($subject)=>(int)$subject['id'],$currentPeriod['subjects']??[]),true);
            $selectedCourses=[];
            foreach($courseIds as $courseId){
                $check=$pdo->prepare('SELECT c.id,LEAST(c.capacity,50) capacity,c.status,c.shift,c.curriculum_subject_id,cs.name curriculum_name,cs.year_level curriculum_year,cs.minimum_year_level,cs.external_requirement FROM courses c LEFT JOIN curriculum_subjects cs ON cs.id=c.curriculum_subject_id WHERE c.id=:id AND c.career_id=:career FOR UPDATE');
                $check->execute(['id'=>$courseId,'career'=>$career]);$course=$check->fetch();
                if(!$course) throw new RuntimeException('Los cursos deben pertenecer a tu carrera.');
                $isCurrent=in_array($courseId,$currentCourseIds,true);
                if(!$isCurrent&&$course['status']!=='active') throw new RuntimeException('Solo puedes matricularte en cursos activos.');
                if(!$isCurrent&&($course['curriculum_subject_id']===null||(int)$course['curriculum_year']!==$year)) throw new RuntimeException('Solo puedes matricular cursos del año que estás cursando.');
                if(!$isCurrent&&!isset($currentPeriodSubjectSet[(int)$course['curriculum_subject_id']])) throw new RuntimeException('Solo puedes matricular materias del período que te corresponde según tu avance.');
                if(!$isCurrent&&$course['curriculum_subject_id']!==null&&isset($completedSubjectSet[(int)$course['curriculum_subject_id']])) throw new RuntimeException('No puedes matricular una materia que ya figura como completada.');
                if(!$isCurrent&&$course['curriculum_subject_id']!==null&&(int)($course['minimum_year_level']??0)>$year) throw new RuntimeException('Tu año cursado no cumple el requisito de año de una materia.');
                if(!$isCurrent&&$course['curriculum_subject_id']!==null&&!empty($course['external_requirement'])&&!isset($verifiedRequirementSet[(int)$course['curriculum_subject_id']])) throw new RuntimeException('Debe verificarse el requisito externo de '.$course['curriculum_name'].'.');
                if(!$isCurrent){$count=$pdo->prepare("SELECT id FROM enrollments WHERE course_id=:course AND status='enrolled' FOR UPDATE");$count->execute(['course'=>$courseId]);if(count($count->fetchAll(PDO::FETCH_COLUMN))>=(int)$course['capacity'])throw new RuntimeException('No hay cupos en uno de los cursos.');}
                $selectedCourses[$courseId]=$course;
            }
            if($enrollmentMode==='block'){
                $blockYearValue=$_POST['block_year']??null;$blockYear=is_scalar($blockYearValue)?filter_var($blockYearValue,FILTER_VALIDATE_INT):false;
                $blockPeriod=is_string($_POST['block_period']??null)?trim($_POST['block_period']):'';
                $blockPartValue=$_POST['block_part']??null;$blockPart=is_scalar($blockPartValue)?filter_var($blockPartValue,FILTER_VALIDATE_INT):false;
                $blockShift=is_string($_POST['block_shift']??null)?(string)$_POST['block_shift']:'';
                if(!is_int($blockYear)||$blockYear!==$year||$blockYear<1||$blockYear>5||$blockPeriod===''||!is_int($blockPart)||$blockPart<1||!in_array($blockShift,['diurno','nocturno'],true)
                    ||!$currentPeriod||$blockYear!==(int)$currentPeriod['year_level']||$blockPeriod!==$currentPeriod['period_label']||$blockPart!==(int)$currentPeriod['part'])throw new RuntimeException('El bloque o la jornada seleccionada no son válidos.');
                $blockSubjects=$currentPeriod['subjects'];
                $expectedBlockSubjects=[];
                foreach($blockSubjects as $subject)if(!isset($completedSubjectSet[(int)$subject['id']]))$expectedBlockSubjects[(int)$subject['id']]=true;
                if(!$expectedBlockSubjects)throw new RuntimeException('Todas las materias de ese bloque ya están completadas.');
                $selectedBlockSubjects=[];
                foreach($blockCourseIds as $blockCourseId){
                    $course=$selectedCourses[$blockCourseId]??null;
                    $subjectId=(int)($course['curriculum_subject_id']??0);
                    if(!$course||$course['shift']!==$blockShift||!isset($expectedBlockSubjects[$subjectId])||isset($selectedBlockSubjects[$subjectId]))throw new RuntimeException('El bloque debe incluir una sola oferta del turno elegido para cada materia pendiente.');
                    $selectedBlockSubjects[$subjectId]=true;
                }
                if(array_diff_key($expectedBlockSubjects,$selectedBlockSubjects)||array_diff_key($selectedBlockSubjects,$expectedBlockSubjects))throw new RuntimeException('Debes seleccionar todas las materias pendientes del bloque.');
                foreach($courseIds as $courseId){
                    if(in_array($courseId,$blockCourseIds,true))continue;
                    $course=$selectedCourses[$courseId]??null;
                    $subjectId=(int)($course['curriculum_subject_id']??0);
                    if(!in_array($courseId,$currentCourseIds,true)||isset($expectedBlockSubjects[$subjectId]))throw new RuntimeException('El bloque solo puede conservar tus cursos matriculados fuera del semestre seleccionado.');
                }
            }
            $selectedSubjectIds=[];
            foreach($selectedCourses as $course)if($course['curriculum_subject_id']!==null){
                $subjectId=(int)$course['curriculum_subject_id'];
                if(isset($selectedSubjectIds[$subjectId]))throw new RuntimeException('Solo puedes matricular una oferta por materia.');
                $selectedSubjectIds[$subjectId]=true;
            }
            if($selectedSubjectIds){
                $marks=implode(',',array_fill(0,count($selectedSubjectIds),'?'));
                $requirements=$pdo->prepare("SELECT cp.subject_id,cp.prerequisite_subject_id,cp.requirement_type,p.code,p.name FROM curriculum_prerequisites cp JOIN curriculum_subjects p ON p.id=cp.prerequisite_subject_id WHERE cp.subject_id IN ($marks)");
                $requirements->execute(array_keys($selectedSubjectIds));$missing=[];
                foreach($requirements->fetchAll() as $requirement){
                    $prerequisiteId=(int)$requirement['prerequisite_subject_id'];
                    if(isset($completedSubjectSet[$prerequisiteId])) continue;
                    if($requirement['requirement_type']==='corequisite'&&isset($selectedSubjectIds[$prerequisiteId])) continue;
                    $missing[]=$requirement['code'].' · '.$requirement['name'];
                }
                if($missing) throw new RuntimeException('Faltan requisitos o correquisitos: '.implode(', ',array_unique($missing)).'.');
            }
            $remove=array_values(array_diff($currentCourseIds,$courseIds));
            if($remove){$marks=implode(',',array_fill(0,count($remove),'?'));$pdo->prepare("UPDATE enrollments SET status='withdrawn' WHERE student_id=? AND status='enrolled' AND course_id IN ($marks)")->execute(array_merge([$studentId],$remove));}
            foreach($newCourseIds as $courseId){
                $pdo->prepare("INSERT INTO enrollments (student_id,course_id,status) VALUES (:student,:course,'enrolled') ON DUPLICATE KEY UPDATE status='enrolled',enrolled_at=CURRENT_TIMESTAMP")->execute(['student'=>$studentId,'course'=>$courseId]);
                $enrollment=(int)$pdo->lastInsertId();
                if(!$enrollment){$q=$pdo->prepare('SELECT id FROM enrollments WHERE student_id=:student AND course_id=:course');$q->execute(['student'=>$studentId,'course'=>$courseId]);$enrollment=(int)$q->fetchColumn();}
                $q=$pdo->prepare('SELECT DISTINCT g.assessment_name FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course');$q->execute(['course'=>$courseId]);
                $assessments=$q->fetchAll(PDO::FETCH_COLUMN);
                foreach($assessments as $assessment)$pdo->prepare('INSERT INTO grades (enrollment_id,assessment_name,score) VALUES (:enrollment,:assessment,NULL) ON DUPLICATE KEY UPDATE id=id')->execute(['enrollment'=>$enrollment,'assessment'=>$assessment]);
            }
            $pdo->prepare('INSERT INTO student_enrollment_periods (student_id,period_number) VALUES (:student,:period)')->execute(['student'=>$studentId,'period'=>$periodNumber]);
            $pdo->commit();audit_log($pdo,$actorId,'save_enrollments','student',$studentId);flash('success','Matrícula confirmada. No podrás cambiarla durante este período.');header('Location: index.php?page=enrollments');exit;
        }
        if ($action === 'student_save') {
            require_roles(['system_admin','career_coordinator']);
            $id=(int)($_POST['student_id']??0); $name=trim((string)($_POST['full_name']??'')); $email=strtolower(trim((string)($_POST['email']??'')));
            $password=(string)($_POST['password']??'');
            $code=''; $career=$actorRole==='system_admin'?(int)($_POST['career_id']??0):$careerId;
            $year=(int)($_POST['year_level']??1); $status=(string)($_POST['student_status']??$_POST['status']??'active');
            $completedSubjectIds=posted_student_subject_ids('completed_subject_ids');
            $verifiedRequirementIds=posted_student_subject_ids('verified_requirement_ids');
            if($name===''||mb_strlen($name)>120||$career<1||$year<1||$year>5||!in_array($status,['active','inactive','graduated'],true)||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)
                ||(!$id&&!password_is_strong($password))||($id&&$password!==''&&!password_is_strong($password))) throw new RuntimeException('Revisa los datos, el correo y la política de contraseña del estudiante.');
            if($actorRole==='career_coordinator'&&$career!==$careerId) throw new RuntimeException('Solo puedes gestionar estudiantes de tu carrera.');
            $careerCheck=$pdo->prepare("SELECT id FROM careers WHERE id=:career AND status='active'");
            $careerCheck->execute(['career'=>$career]);
            if(!$careerCheck->fetch()) throw new RuntimeException('Selecciona una carrera activa.');
            $pdo->beginTransaction();
            if($id){
                $find=$pdo->prepare('SELECT id,user_id,student_code FROM students WHERE id=:id'.($actorRole==='career_coordinator'?' AND career_id=:career':'').' LIMIT 1'); $p=['id'=>$id]; if($actorRole==='career_coordinator')$p['career']=$careerId; $find->execute($p); $old=$find->fetch();
                if(!$old) throw new RuntimeException('Estudiante fuera de tu ámbito.');
                $code=(string)$old['student_code'];
                $linkedUserId=(int)($old['user_id']??0);
                if(!$linkedUserId){
                    if(!password_is_strong($password)) throw new RuntimeException('Establece una contraseña segura para crear la cuenta del estudiante.');
                    $linkedUserId=create_student_user_account($pdo,$career,$name,$email,$password);
                }
                $pdo->prepare('UPDATE students SET user_id=:user,career_id=:career,full_name=:name,email=:email,year_level=:year,status=:status WHERE id=:id')
                    ->execute(['user'=>$linkedUserId,'career'=>$career,'name'=>$name,'email'=>$email,'year'=>$year,'status'=>$status,'id'=>$id]);
                $userUpdate='UPDATE users SET full_name=:name,email=:email,career_id=:career';
                $userParams=['name'=>$name,'email'=>$email,'career'=>$career,'id'=>$linkedUserId];
                if($password!==''){
                    $userUpdate.=',password_hash=:hash';
                    $userParams['hash']=password_hash($password,PASSWORD_DEFAULT);
                }
                $pdo->prepare($userUpdate.' WHERE id=:id')->execute($userParams);
            } else {
                $linkedUserId=create_student_user_account($pdo,$career,$name,$email,$password);
                $createdStudent=create_student_profile_record($pdo,$linkedUserId,$career,$name,$email,$year,$status); $id=$createdStudent['id']; $code=$createdStudent['student_code'];
                $verifiedRequirementIds=student_initial_requirement_verification_ids($pdo,$career,$verifiedRequirementIds);
            }
            save_student_curriculum_history($pdo,$id,$career,$actorId,$completedSubjectIds,$verifiedRequirementIds);
            $pdo->commit(); audit_log($pdo,$actorId,'save','student',$id,$code); flash('success','Estudiante guardado.'); header('Location: index.php?page=students'); exit;
        }
        if ($action === 'student_delete') {
            require_roles(['system_admin','career_coordinator']); $id=(int)($_POST['student_id']??0);
            $find=$pdo->prepare('SELECT id,student_code FROM students WHERE id=:id'.($actorRole==='career_coordinator'?' AND career_id=:career':'').' LIMIT 1'); $p=['id'=>$id]; if($actorRole==='career_coordinator')$p['career']=$careerId; $find->execute($p); $row=$find->fetch(); if(!$row)throw new RuntimeException('Estudiante fuera de tu ámbito.');
            $pdo->prepare('DELETE FROM students WHERE id=:id')->execute(['id'=>$id]); audit_log($pdo,$actorId,'delete','student',$id,$row['student_code']); flash('success','Estudiante eliminado.'); header('Location: index.php?page=students'); exit;
        }
        if ($action === 'course_save') {
            require_roles(['system_admin','career_coordinator']); $id=(int)($_POST['course_id']??0); $career=$actorRole==='system_admin'?(int)($_POST['career_id']??0):$careerId;
            $code=strtoupper(trim((string)($_POST['code']??''))); $name=trim((string)($_POST['name']??'')); $teacher=(int)($_POST['teacher_id']??0); $curriculumSubjectId=(int)($_POST['curriculum_subject_id']??0); $shift=(string)($_POST['shift']??''); $credits=(int)($_POST['credits']??3); $capacity=(int)($_POST['capacity']??30); $status=(string)($_POST['status']??'active');
            if($code===''||$name===''||$career<1||$teacher<1||$credits<1||$credits>10||$capacity<1||$capacity>50||!in_array($status,['active','inactive'],true)||!in_array($shift,['diurno','nocturno'],true))throw new RuntimeException('Revisa los datos del curso. El cupo debe estar entre 1 y 50.');
            if($actorRole==='career_coordinator'&&$career!==$careerId)throw new RuntimeException('Solo puedes gestionar cursos de tu carrera.');
            if($curriculumSubjectId){$check=$pdo->prepare('SELECT id FROM curriculum_subjects WHERE id=:id AND career_id=:career');$check->execute(['id'=>$curriculumSubjectId,'career'=>$career]);if(!$check->fetch())throw new RuntimeException('La materia del plan debe pertenecer a la misma carrera del curso.');}
            else $curriculumSubjectId=null;
            $check=$pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id AND r.access_profile='teacher' AND u.career_id=:career AND u.status='active'"); $check->execute(['id'=>$teacher,'career'=>$career]); if(!$check->fetch())throw new RuntimeException('Selecciona un docente activo de la carrera.');
            if($id){$find=$pdo->prepare('SELECT id FROM courses WHERE id=:id'.($actorRole==='career_coordinator'?' AND career_id=:career':''));$p=['id'=>$id];if($actorRole==='career_coordinator')$p['career']=$careerId;$find->execute($p);if(!$find->fetch())throw new RuntimeException('Curso fuera de tu ámbito.');$pdo->prepare('UPDATE courses SET career_id=:career,curriculum_subject_id=:subject,teacher_id=:teacher,code=:code,name=:name,shift=:shift,credits=:credits,capacity=:capacity,status=:status WHERE id=:id')->execute(['career'=>$career,'subject'=>$curriculumSubjectId,'teacher'=>$teacher,'code'=>$code,'name'=>$name,'shift'=>$shift,'credits'=>$credits,'capacity'=>$capacity,'status'=>$status,'id'=>$id]);}
            else{$pdo->prepare('INSERT INTO courses (career_id,curriculum_subject_id,teacher_id,code,name,shift,credits,capacity,status) VALUES (:career,:subject,:teacher,:code,:name,:shift,:credits,:capacity,:status)')->execute(['career'=>$career,'subject'=>$curriculumSubjectId,'teacher'=>$teacher,'code'=>$code,'name'=>$name,'shift'=>$shift,'credits'=>$credits,'capacity'=>$capacity,'status'=>$status]);$id=(int)$pdo->lastInsertId();}
            audit_log($pdo,$actorId,'save','course',$id,$code); flash('success','Curso guardado.'); header('Location: index.php?page=courses'); exit;
        }
        if ($action === 'course_delete') {
            require_roles(['system_admin','career_coordinator']);$id=(int)($_POST['course_id']??0);$find=$pdo->prepare('SELECT code FROM courses WHERE id=:id'.($actorRole==='career_coordinator'?' AND career_id=:career':''));$p=['id'=>$id];if($actorRole==='career_coordinator')$p['career']=$careerId;$find->execute($p);$row=$find->fetch();if(!$row)throw new RuntimeException('Curso fuera de tu ámbito.');$pdo->prepare('DELETE FROM courses WHERE id=:id')->execute(['id'=>$id]);audit_log($pdo,$actorId,'delete','course',$id,$row['code']);flash('success','Curso eliminado.');header('Location: index.php?page=courses');exit;
        }
        if ($action === 'grade_assessment_create') {
            require_roles(['system_admin','teacher']);
            $courseId=filter_var($_POST['course_id']??null,FILTER_VALIDATE_INT);$assessmentName=is_string($_POST['assessment_name']??null)?trim($_POST['assessment_name']):'';
            if(!is_int($courseId))$courseId=0;
            if($courseId<1||$assessmentName===''||mb_strlen($assessmentName,'UTF-8')>80)throw new RuntimeException('Ingresa un nombre de calificación de hasta 80 caracteres.');
            $pdo->beginTransaction();
            $find=$pdo->prepare('SELECT id,teacher_id FROM courses WHERE id=:id FOR UPDATE');$find->execute(['id'=>$courseId]);$course=$find->fetch();
            if(!$course||($actorRole==='teacher'&&(int)$course['teacher_id']!==$actorId))throw new RuntimeException('No tienes permiso para agregar calificaciones a esta materia.');
            $exists=$pdo->prepare('SELECT 1 FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course AND g.assessment_name=:name LIMIT 1');$exists->execute(['course'=>$courseId,'name'=>$assessmentName]);
            if($exists->fetchColumn()!==false)throw new RuntimeException('Ya existe una calificación con ese nombre en esta materia.');
            $enrollments=$pdo->prepare("SELECT id FROM enrollments WHERE course_id=:course AND status='enrolled'");$enrollments->execute(['course'=>$courseId]);$enrollmentIds=array_map('intval',$enrollments->fetchAll(PDO::FETCH_COLUMN));
            if(!$enrollmentIds)throw new RuntimeException('No hay estudiantes matriculados en esta materia.');
            $insert=$pdo->prepare('INSERT INTO grades (enrollment_id,assessment_name,score) VALUES (:enrollment,:name,NULL)');
            foreach($enrollmentIds as $enrollmentId)$insert->execute(['enrollment'=>$enrollmentId,'name'=>$assessmentName]);
            $pdo->commit();audit_log($pdo,$actorId,'create_grade_assessment','course',$courseId,$assessmentName);flash('success','La evaluación se agregó para los estudiantes matriculados.');header('Location: index.php?page=grades&course='.$courseId);exit;
        }
        if ($action === 'grade_assessment_rename') {
            require_roles(['system_admin','teacher']);
            $courseId=filter_var($_POST['course_id']??null,FILTER_VALIDATE_INT);$oldName=is_string($_POST['old_name']??null)?trim($_POST['old_name']):'';$newName=is_string($_POST['new_name']??null)?trim($_POST['new_name']):'';
            if(!is_int($courseId))$courseId=0;
            if($courseId<1||$oldName===''||$newName===''||mb_strlen($newName,'UTF-8')>80)throw new RuntimeException('Ingresa un nombre de evaluación de hasta 80 caracteres.');
            if($oldName===$newName)throw new RuntimeException('El nuevo nombre debe ser diferente.');
            $pdo->beginTransaction();
            $find=$pdo->prepare('SELECT id,teacher_id FROM courses WHERE id=:id FOR UPDATE');$find->execute(['id'=>$courseId]);$course=$find->fetch();
            if(!$course||($actorRole==='teacher'&&(int)$course['teacher_id']!==$actorId))throw new RuntimeException('No tienes permiso para modificar las evaluaciones de esta materia.');
            $exists=$pdo->prepare('SELECT 1 FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course AND g.assessment_name=:name LIMIT 1');$exists->execute(['course'=>$courseId,'name'=>$oldName]);
            if($exists->fetchColumn()===false)throw new RuntimeException('No se encontró esa evaluación en la materia.');
            $duplicate=$pdo->prepare('SELECT 1 FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course AND g.assessment_name=:name LIMIT 1');$duplicate->execute(['course'=>$courseId,'name'=>$newName]);
            if($duplicate->fetchColumn()!==false)throw new RuntimeException('Ya existe una evaluación con ese nombre en esta materia.');
            $rename=$pdo->prepare('UPDATE grades g JOIN enrollments e ON e.id=g.enrollment_id SET g.assessment_name=:new_name WHERE e.course_id=:course AND g.assessment_name=:old_name');
            $rename->execute(['new_name'=>$newName,'course'=>$courseId,'old_name'=>$oldName]);
            $pdo->commit();audit_log($pdo,$actorId,'rename_grade_assessment','course',$courseId,$oldName.' → '.$newName);flash('success','La evaluación fue renombrada.');header('Location: index.php?page=grades&course='.$courseId);exit;
        }
        if ($action === 'grade_assessment_delete') {
            require_roles(['system_admin','teacher']);
            $courseId=filter_var($_POST['course_id']??null,FILTER_VALIDATE_INT);$assessmentName=is_string($_POST['assessment_name']??null)?trim($_POST['assessment_name']):'';
            if(!is_int($courseId))$courseId=0;
            if($courseId<1||$assessmentName==='')throw new RuntimeException('No se indicó una evaluación válida.');
            $pdo->beginTransaction();
            $find=$pdo->prepare('SELECT id,teacher_id FROM courses WHERE id=:id FOR UPDATE');$find->execute(['id'=>$courseId]);$course=$find->fetch();
            if(!$course||($actorRole==='teacher'&&(int)$course['teacher_id']!==$actorId))throw new RuntimeException('No tienes permiso para eliminar evaluaciones de esta materia.');
            $exists=$pdo->prepare('SELECT 1 FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course AND g.assessment_name=:name LIMIT 1');$exists->execute(['course'=>$courseId,'name'=>$assessmentName]);
            if($exists->fetchColumn()===false)throw new RuntimeException('No se encontró esa evaluación en la materia.');
            $delete=$pdo->prepare('DELETE g FROM grades g JOIN enrollments e ON e.id=g.enrollment_id WHERE e.course_id=:course AND g.assessment_name=:name');$delete->execute(['course'=>$courseId,'name'=>$assessmentName]);
            $pdo->commit();audit_log($pdo,$actorId,'delete_grade_assessment','course',$courseId,$assessmentName);flash('success','La evaluación y sus notas fueron eliminadas.');header('Location: index.php?page=grades&course='.$courseId);exit;
        }
        if ($action === 'grade_save') {
            require_roles(['system_admin','teacher']);$id=(int)($_POST['grade_id']??0);$value=trim((string)($_POST['score']??''));$score=$value===''?null:filter_var($value,FILTER_VALIDATE_FLOAT);if($value!==''&&($score===false||$score<0||$score>100))throw new RuntimeException('La nota debe estar entre 0 y 100.');
            $find=$pdo->prepare('SELECT g.id,c.teacher_id FROM grades g JOIN enrollments e ON e.id=g.enrollment_id JOIN courses c ON c.id=e.course_id WHERE g.id=:id');$find->execute(['id'=>$id]);$row=$find->fetch();if(!$row||($actorRole==='teacher'&&(int)$row['teacher_id']!==$actorId))throw new RuntimeException('Solo puedes modificar notas de tus cursos.');$pdo->prepare('UPDATE grades SET score=:score,updated_by=:actor WHERE id=:id')->execute(['score'=>$score,'actor'=>$actorId,'id'=>$id]);audit_log($pdo,$actorId,'update_grade','grade',$id);flash('success','Calificación actualizada.');$returnCourse=(int)($_POST['return_course']??0);header('Location: index.php?page=grades'.($returnCourse>0?'&course='.$returnCourse:''));exit;
        }
        if (str_starts_with($action, 'user_') || str_starts_with($action, 'role_')) {
            if (!in_array('users', $allowed, true)) {
                throw new RuntimeException('No tienes acceso a Usuarios y roles.');
            }
            handle_user_management_action($pdo, $actorId, $careerId, $action);
        }
        throw new RuntimeException('Acción no reconocida.');
    } catch (Throwable $exception) {
        if($pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();
        error_log('EduCore request: '.$exception->getMessage()); flash('error',$exception instanceof PDOException?'No se pudo guardar; revisa que los datos únicos no estén repetidos.':$exception->getMessage()); header('Location: index.php?page='.rawurlencode($returnPage)); exit;
    }
}

$flashMessage=$_SESSION['flash']??null;unset($_SESSION['flash']);
if(!$user): ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Iniciar sesión · EduCore</title><link rel="stylesheet" href="style.css?v=actions-20261122"><link rel="stylesheet" href="app.css?v=enrollment-blocks-20261203"></head><body class="auth-page"><main class="auth-card"><a class="brand auth-brand" href="index.php"><span class="brand-mark">E</span><span class="brand-copy"><strong>EduCore</strong><small>GESTIÓN ACADÉMICA</small></span></a><p class="eyebrow">PLATAFORMA UNIVERSITARIA</p><h1>Tu campus,<br><span>en armonía.</span></h1><p class="page-subtitle">Ingresa con tu cuenta institucional.</p><?php if($databaseError):?><div class="alert alert-error">MySQL no está disponible. Inicia el servicio e importa database/schema.sql.</div><?php endif;?><?php if($flashMessage):?><div class="alert alert-<?=e($flashMessage['type'])?>" role="status"><?=e($flashMessage['message'])?></div><?php endif;?><form method="post" class="auth-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="login"><label class="form-field"><span>Correo institucional</span><input type="email" name="email" required autocomplete="username"></label><label class="form-field"><span>Contraseña</span><input type="password" name="password" required autocomplete="current-password"></label><button class="button-primary auth-submit" type="submit">Iniciar sesión <span>→</span></button></form></main></body></html><?php exit; endif;

try {
    $careerRows=$pdo->query("SELECT c.id,CONCAT(COALESCE(CONCAT(f.name,' · '),''),c.name) name,c.code,f.name faculty_name FROM careers c LEFT JOIN faculties f ON f.id=c.faculty_id WHERE c.status='active' ORDER BY f.name,c.name")->fetchAll();
    $periodSetting=$pdo->query('SELECT is_open,period_number FROM enrollment_period_settings WHERE id=1')->fetch();
    if(!$periodSetting) throw new RuntimeException('No se encontró la configuración del período de matrícula.');
    $enrollmentPeriodOpen=(bool)$periodSetting['is_open'];$enrollmentPeriodNumber=(int)$periodSetting['period_number'];
    $careerId=(int)($user['career_id']??0);$studentId=null;
    $academicIndex=null;
    if($role==='student'){$q=$pdo->prepare('SELECT id FROM students WHERE user_id=:id');$q->execute(['id'=>$user['id']]);$studentId=$q->fetchColumn();}
    if($page==='faculties'){
        $facultyRows=$pdo->query("SELECT f.id faculty_id,f.name faculty_name,f.code faculty_code,c.id career_id,c.name career_name,c.code career_code,(SELECT COUNT(*) FROM courses co WHERE co.career_id=c.id AND co.status='active') course_count,(SELECT COUNT(*) FROM students s WHERE s.career_id=c.id AND s.status='active') student_count FROM faculties f LEFT JOIN careers c ON c.faculty_id=f.id AND c.status='active' ORDER BY f.name,c.name")->fetchAll();
        $faculties=[];
        foreach($facultyRows as $row){
            $id=(int)$row['faculty_id'];
            if(!isset($faculties[$id]))$faculties[$id]=['name'=>$row['faculty_name'],'code'=>$row['faculty_code'],'careers'=>[]];
            if($row['career_id']!==null)$faculties[$id]['careers'][]=['name'=>$row['career_name'],'code'=>$row['career_code'],'courses'=>(int)$row['course_count'],'students'=>(int)$row['student_count']];
        }
    }
    if($page==='dashboard'){
        $courseSql="SELECT COUNT(*) FROM courses WHERE status='active'";$studentSql="SELECT COUNT(*) FROM students WHERE status='active'";
        if($isCoordinator){$q=$pdo->prepare($courseSql.' AND career_id=:career');$q->execute(['career'=>$careerId]);$activeCourses=(int)$q->fetchColumn();$q=$pdo->prepare($studentSql.' AND career_id=:career');$q->execute(['career'=>$careerId]);$activeStudents=(int)$q->fetchColumn();}
        elseif($isTeacher){$q=$pdo->prepare($courseSql.' AND teacher_id=:id');$q->execute(['id'=>$user['id']]);$activeCourses=(int)$q->fetchColumn();$q=$pdo->prepare("SELECT COUNT(DISTINCT e.student_id) FROM enrollments e JOIN courses c ON c.id=e.course_id WHERE c.teacher_id=:id AND e.status='enrolled'");$q->execute(['id'=>$user['id']]);$activeStudents=(int)$q->fetchColumn();}
        elseif($role==='student'){$q=$pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id=:id AND status='enrolled'");$q->execute(['id'=>$studentId?:0]);$activeCourses=(int)$q->fetchColumn();$activeStudents=1;if($studentId){$q=$pdo->prepare('SELECT SUM(course_average * credits) / NULLIF(SUM(credits), 0) FROM (SELECT c.id, c.credits, AVG(g.score) AS course_average FROM grades g JOIN enrollments e ON e.id=g.enrollment_id JOIN courses c ON c.id=e.course_id WHERE e.student_id=:student AND e.status=\'enrolled\' AND g.score IS NOT NULL GROUP BY c.id,c.credits) AS course_scores');$q->execute(['student'=>$studentId]);$index=$q->fetchColumn();$academicIndex=$index===null?null:(float)$index;}}
        else{$activeCourses=(int)$pdo->query($courseSql)->fetchColumn();$activeStudents=(int)$pdo->query($studentSql)->fetchColumn();}
        $sql="SELECT COUNT(*) FROM grades g JOIN enrollments e ON e.id=g.enrollment_id JOIN courses c ON c.id=e.course_id WHERE g.score IS NULL";$params=[];if($isTeacher){$sql.=' AND c.teacher_id=:id';$params['id']=$user['id'];}elseif($isCoordinator){$sql.=' AND c.career_id=:id';$params['id']=$careerId;}elseif($role==='student'){$sql.=' AND e.student_id=:id';$params['id']=$studentId?:0;}$q=$pdo->prepare($sql);$q->execute($params);$pendingGrades=(int)$q->fetchColumn();
    }
    if($page==='courses'){
        $sql="SELECT c.*,ca.name career_name,u.full_name teacher_name,COUNT(DISTINCT CASE WHEN e.status='enrolled' THEN e.id END) enrolled FROM courses c JOIN careers ca ON ca.id=c.career_id JOIN users u ON u.id=c.teacher_id LEFT JOIN enrollments e ON e.course_id=c.id";$where=[];$params=[];
        if($isCoordinator){$where[]='c.career_id=:career';$params['career']=$careerId;}elseif($isTeacher){$where[]='c.teacher_id=:teacher';$params['teacher']=$user['id'];}elseif($role==='student'){if($studentId){$sql.=' JOIN enrollments own ON own.course_id=c.id';$where[]="own.student_id=:student AND own.status='enrolled'";$params['student']=$studentId;}else $where[]='1=0';}
        if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' GROUP BY c.id,ca.name,u.full_name ORDER BY ca.name,c.code';$q=$pdo->prepare($sql);$q->execute($params);$courses=$q->fetchAll();
        $editCourse=null;$id=(int)($_GET['edit']??0);if($id&&in_array($role,['system_admin','career_coordinator'],true)){$q=$pdo->prepare('SELECT * FROM courses WHERE id=:id'.($isCoordinator?' AND career_id=:career':''));$p=['id'=>$id];if($isCoordinator)$p['career']=$careerId;$q->execute($p);$editCourse=$q->fetch()?:null;}
        $teacherSql="SELECT u.id,u.full_name,u.career_id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.access_profile='teacher' AND u.status='active'".($isCoordinator?' AND u.career_id=:career':'').' ORDER BY u.full_name';$q=$pdo->prepare($teacherSql);$q->execute($isCoordinator?['career'=>$careerId]:[]);$teachers=$q->fetchAll();
        $curriculumSql='SELECT cs.id,cs.career_id,cs.code,cs.name,cs.year_level,ca.name career_name FROM curriculum_subjects cs JOIN careers ca ON ca.id=cs.career_id WHERE ca.status=\'active\''.($isCoordinator?' AND cs.career_id=:career':'').' ORDER BY ca.name,cs.year_level,cs.subject_number';
        $q=$pdo->prepare($curriculumSql);$q->execute($isCoordinator?['career'=>$careerId]:[]);$curriculumSubjects=$q->fetchAll();
    }
    if($page==='students'){
        $sql="SELECT s.*,COALESCE(s.email,lu.email,'') email,ca.name career_name,COUNT(DISTINCT CASE WHEN e.status='enrolled' THEN e.id END) course_count FROM students s JOIN careers ca ON ca.id=s.career_id LEFT JOIN users lu ON lu.id=s.user_id LEFT JOIN enrollments e ON e.student_id=s.id";$where=[];$params=[];
        if($isCoordinator){$where[]='s.career_id=:career';$params['career']=$careerId;}elseif($role==='student'){$where[]='s.user_id=:user';$params['user']=$user['id'];}if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' GROUP BY s.id,ca.name,lu.email ORDER BY s.student_code';$q=$pdo->prepare($sql);$q->execute($params);$students=$q->fetchAll();
        $editStudent=null;$completedSubjectIds=[];$verifiedRequirementIds=[];$id=(int)($_GET['edit']??0);
        if($id&&in_array($role,['system_admin','career_coordinator'],true)){
            $q=$pdo->prepare('SELECT s.*,COALESCE(lu.email,s.email,\'\') email FROM students s LEFT JOIN users lu ON lu.id=s.user_id WHERE s.id=:id'.($isCoordinator?' AND s.career_id=:career':''));$p=['id'=>$id];if($isCoordinator)$p['career']=$careerId;$q->execute($p);$editStudent=$q->fetch()?:null;
            if($editStudent){
                $q=$pdo->prepare('SELECT subject_id FROM student_completed_subjects WHERE student_id=:id');$q->execute(['id'=>$id]);$completedSubjectIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
                $q=$pdo->prepare('SELECT subject_id FROM student_requirement_verifications WHERE student_id=:id');$q->execute(['id'=>$id]);$verifiedRequirementIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            }
        }
        $curriculumSql='SELECT cs.id,cs.career_id,ca.name career_name,cs.subject_number,cs.code,cs.name,cs.year_level,cs.period_label,cs.external_requirement FROM curriculum_subjects cs JOIN careers ca ON ca.id=cs.career_id WHERE ca.status=\'active\''.($isCoordinator?' AND cs.career_id=:career':'').' ORDER BY ca.name,cs.year_level,cs.subject_number';
        $q=$pdo->prepare($curriculumSql);$q->execute($isCoordinator?['career'=>$careerId]:[]);$curriculumSubjects=$q->fetchAll();
        $completedSubjectSet=array_fill_keys($completedSubjectIds,true);$verifiedRequirementSet=array_fill_keys($verifiedRequirementIds,true);
    }
    if($page==='enrollments'){
        $availableCourses=[];$enrolledCourseIds=[];$studentProfile=null;$enrollmentCount=0;$enrollmentBlocks=[];
        if($role==='student'){
            if($studentId){
                $q=$pdo->prepare("SELECT s.id,s.career_id,s.year_level,ca.code career_code FROM students s JOIN careers ca ON ca.id=s.career_id WHERE s.id=:id AND s.status='active'");$q->execute(['id'=>(int)$studentId]);$studentProfile=$q->fetch()?:null;
            }
            if($studentProfile){
                $enrollmentStudentId=(int)$studentProfile['id'];$studentCareerId=(int)$studentProfile['career_id'];
                $q=$pdo->prepare("SELECT course_id FROM enrollments WHERE student_id=:student AND status='enrolled'");$q->execute(['student'=>$enrollmentStudentId]);$enrolledCourseIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
                if($enrollmentPeriodOpen){
                    $q=$pdo->prepare('SELECT 1 FROM student_enrollment_periods WHERE student_id=:student AND period_number=:period');$q->execute(['student'=>$enrollmentStudentId,'period'=>$enrollmentPeriodNumber]);$enrollmentLocked=(bool)$q->fetchColumn();
                }
                $q=$pdo->prepare('SELECT subject_id FROM student_completed_subjects WHERE student_id=:student');$q->execute(['student'=>$enrollmentStudentId]);$completedSubjectSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
                $q=$pdo->prepare('SELECT subject_id FROM student_requirement_verifications WHERE student_id=:student');$q->execute(['student'=>$enrollmentStudentId]);$verifiedRequirementSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
                $q=$pdo->prepare("SELECT c.id,c.code,c.name,c.status,c.shift,LEAST(c.capacity,50) capacity,c.curriculum_subject_id,cs.code curriculum_code,cs.name curriculum_name,cs.subject_number,cs.year_level curriculum_year,cs.period_label,cs.minimum_year_level,cs.external_requirement,COUNT(DISTINCT CASE WHEN e.status='enrolled' THEN e.id END) enrolled FROM courses c LEFT JOIN curriculum_subjects cs ON cs.id=c.curriculum_subject_id LEFT JOIN enrollments e ON e.course_id=c.id WHERE c.career_id=:career AND (c.status='active' OR EXISTS (SELECT 1 FROM enrollments own WHERE own.course_id=c.id AND own.student_id=:student AND own.status='enrolled')) GROUP BY c.id,cs.code,cs.name,cs.subject_number,cs.year_level,cs.period_label,cs.minimum_year_level,cs.external_requirement ORDER BY c.code");
                $q->execute(['career'=>$studentCareerId,'student'=>$enrollmentStudentId]);$availableCourses=$q->fetchAll();
                $q=$pdo->prepare('SELECT id,subject_number,code,name,year_level,period_label,minimum_year_level,external_requirement FROM curriculum_subjects WHERE career_id=:career ORDER BY year_level,subject_number');$q->execute(['career'=>$studentCareerId]);$curriculumSubjects=$q->fetchAll();
                $subjectIds=array_map(static fn($subject)=>(int)$subject['id'],$curriculumSubjects);
                $curriculumRequirements=[];
                if($subjectIds){
                    $marks=implode(',',array_fill(0,count($subjectIds),'?'));
                    $q=$pdo->prepare("SELECT cp.subject_id,cp.prerequisite_subject_id,cp.requirement_type,p.code,p.name FROM curriculum_prerequisites cp JOIN curriculum_subjects p ON p.id=cp.prerequisite_subject_id WHERE cp.subject_id IN ($marks)");
                    $q->execute($subjectIds);
                    foreach($q->fetchAll() as $requirement)$curriculumRequirements[(int)$requirement['subject_id']][]=$requirement;
                }
                $studentYearLevel=(int)$studentProfile['year_level'];$studentCareerCode=(string)$studentProfile['career_code'];
                $periodGroups=student_enrollment_period_groups($curriculumSubjects,$studentCareerCode);
                $currentPeriod=current_student_enrollment_period($periodGroups,$studentYearLevel,$completedSubjectSet);
                $currentPeriodSubjectSet=array_fill_keys(array_map(static fn($subject)=>(int)$subject['id'],$currentPeriod['subjects']??[]),true);
                foreach($availableCourses as &$course){
                    $course['can_enroll']=$course['status']==='active';$course['already_completed']=false;$course['missing_prerequisites']=[];$course['corequisites']=[];
                    $isCurrent=in_array((int)$course['id'],$enrolledCourseIds,true);
                    if(!$isCurrent&&(int)$course['enrolled']>=(int)$course['capacity'])$course['can_enroll']=false;
                    $subjectId=(int)($course['curriculum_subject_id']??0);
                    if(!$subjectId){$course['can_enroll']=false;continue;}
                    if((int)$course['curriculum_year']!==$studentYearLevel)$course['can_enroll']=false;
                    if(!isset($currentPeriodSubjectSet[$subjectId]))$course['can_enroll']=false;
                    if(isset($completedSubjectSet[$subjectId])){$course['can_enroll']=false;$course['already_completed']=true;}
                    foreach($curriculumRequirements[$subjectId]??[] as $requirement){
                        $prerequisiteId=(int)$requirement['prerequisite_subject_id'];
                        if(isset($completedSubjectSet[$prerequisiteId]))continue;
                        if($requirement['requirement_type']==='corequisite')$course['corequisites'][]=$requirement;
                        else $course['missing_prerequisites'][]=$requirement;
                    }
                    if($course['missing_prerequisites']||(int)($course['minimum_year_level']??0)>$studentYearLevel)$course['can_enroll']=false;
                    if(!empty($course['external_requirement'])&&!isset($verifiedRequirementSet[$subjectId]))$course['can_enroll']=false;
                }
                unset($course);
                $availableCourses=array_values(array_filter($availableCourses,static fn($course)=>$course['can_enroll']||in_array((int)$course['id'],$enrolledCourseIds,true)));
                $enrolledSubjectSet=[];
                foreach($availableCourses as $course)if(in_array((int)$course['id'],$enrolledCourseIds,true)&&(int)($course['curriculum_subject_id']??0)>0)$enrolledSubjectSet[(int)$course['curriculum_subject_id']]=true;
                if($currentPeriod){
                    $periodSubjects=$currentPeriod['subjects'];
                    $blockSubjectSet=array_fill_keys(array_map(static fn($subject)=>(int)$subject['id'],$periodSubjects),true);
                    $pendingBlockIds=[];
                    foreach($periodSubjects as $subject)if(!isset($completedSubjectSet[(int)$subject['id']]))$pendingBlockIds[]=(int)$subject['id'];
                    $keepCourseIds=[];
                    foreach($availableCourses as $course){
                        $courseId=(int)$course['id'];$subjectId=(int)($course['curriculum_subject_id']??0);
                        if(in_array($courseId,$enrolledCourseIds,true)&&!in_array($subjectId,$pendingBlockIds,true))$keepCourseIds[]=$courseId;
                    }
                    foreach(['diurno','nocturno'] as $shift){
                        $blockReady=true;$blockReasons=[];$blockRows=[];$newBlockCourseCount=0;
                        foreach($periodSubjects as $subject){
                            $subjectId=(int)$subject['id'];$isCompleted=isset($completedSubjectSet[$subjectId]);$options=[];
                            if(!$isCompleted){
                                $hasCurrentCourse=false;
                                foreach($availableCourses as $course){
                                    if((int)($course['curriculum_subject_id']??0)===$subjectId&&in_array((int)$course['id'],$enrolledCourseIds,true)&&$course['shift']!==$shift){
                                        $blockReady=false;$blockReasons[]='Ya tienes una oferta matriculada de '.$subject['code'].' en otra jornada; no puedes cambiarla.';
                                    }
                                }
                                if((int)($subject['minimum_year_level']??0)>$studentYearLevel){$blockReady=false;$blockReasons[]='Año cursado insuficiente para '.$subject['code'].'.';}
                                if(!empty($subject['external_requirement'])&&!isset($verifiedRequirementSet[$subjectId])){$blockReady=false;$blockReasons[]='Requisito externo pendiente para '.$subject['code'].'.';}
                                foreach($curriculumRequirements[$subjectId]??[] as $requirement){
                                    $prerequisiteId=(int)$requirement['prerequisite_subject_id'];
                                    if(isset($completedSubjectSet[$prerequisiteId]))continue;
                                    if($requirement['requirement_type']==='corequisite'&&(isset($blockSubjectSet[$prerequisiteId])||isset($enrolledSubjectSet[$prerequisiteId])))continue;
                                    $blockReady=false;$blockReasons[]='Falta requisito '.$requirement['code'].' para '.$subject['code'].'.';
                                }
                                foreach($availableCourses as $course){
                                    if((int)($course['curriculum_subject_id']??0)!==$subjectId||$course['shift']!==$shift)continue;
                                    $isCurrent=in_array((int)$course['id'],$enrolledCourseIds,true);
                                    if($isCurrent)$hasCurrentCourse=true;
                                    if(!$isCurrent&&($course['status']!=='active'||(int)$course['enrolled']>=(int)$course['capacity']))continue;
                                    $options[]=$course;
                                }
                                if(!$hasCurrentCourse)$newBlockCourseCount++;
                                if(!$options){$blockReady=false;$blockReasons[]='No hay oferta con cupo en turno '.ucfirst($shift).' para '.$subject['code'].'.';}
                            }
                            $blockRows[]=['id'=>$subjectId,'code'=>$subject['code'],'name'=>$subject['name'],'completed'=>$isCompleted,'offerings'=>$options];
                        }
                        if($newBlockCourseCount>6){$blockReady=false;$blockReasons[]='Este bloque supera el máximo de seis cursos nuevos por período.';}
                        $enrollmentBlocks[]=['year_level'=>$currentPeriod['year_level'],'period_label'=>$currentPeriod['period_label'],'part'=>$currentPeriod['part'],'display_label'=>$currentPeriod['display_label'],'shift'=>$shift,'ready'=>$blockReady,'reasons'=>array_values(array_unique($blockReasons)),'subjects'=>$blockRows,'keep_course_ids'=>$keepCourseIds,'course_count'=>$newBlockCourseCount];
                    }
                }
            }
        }else{
            $sql="SELECT COUNT(*) FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.status='enrolled'";$params=[];
            if($isCoordinator){$sql.=' AND s.career_id=:career';$params['career']=$careerId;}
            $q=$pdo->prepare($sql);$q->execute($params);$enrollmentCount=(int)$q->fetchColumn();
        }
    }
    if($page==='schedule'){
        $sql='SELECT sc.*,c.id course_id,c.code,c.name course_name,c.shift course_shift,ca.name career_name,u.full_name teacher_name FROM schedules sc JOIN courses c ON c.id=sc.course_id JOIN careers ca ON ca.id=c.career_id JOIN users u ON u.id=c.teacher_id';$where=["c.status='active'"];$params=[];
        if($isTeacher){$where[]='c.teacher_id=:id';$params['id']=$user['id'];}elseif($isCoordinator){$where[]='c.career_id=:id';$params['id']=$careerId;}elseif($role==='student'){if($studentId){$sql.=' JOIN enrollments e ON e.course_id=c.id';$where[]="e.student_id=:id AND e.status='enrolled'";$params['id']=$studentId;}else $where[]='1=0';}
        if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' ORDER BY sc.weekday,sc.starts_at,c.code';$q=$pdo->prepare($sql);$q->execute($params);$scheduleRows=$q->fetchAll();
    }
    if($page==='grades'){
        $sql='SELECT g.id grade_id,g.assessment_name,g.score,e.id enrollment_id,c.id course_id,c.code,c.name course_name,c.teacher_id,s.id student_id,s.student_code,COALESCE(s.full_name,lu.full_name) student_name,ca.name career_name FROM grades g JOIN enrollments e ON e.id=g.enrollment_id JOIN courses c ON c.id=e.course_id JOIN students s ON s.id=e.student_id LEFT JOIN users lu ON lu.id=s.user_id JOIN careers ca ON ca.id=c.career_id';$where=[];$params=[];
        if($isTeacher){$where[]='c.teacher_id=:teacher';$params['teacher']=$user['id'];$where[]="e.status='enrolled'";}elseif($isSystemAdmin){$where[]="e.status='enrolled'";}elseif($isCoordinator){$where[]='c.career_id=:career';$params['career']=$careerId;}elseif($role==='student'){if($studentId){$where[]='s.id=:student';$params['student']=$studentId;}else $where[]='1=0';}if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' ORDER BY ca.name,s.student_code,c.code,g.assessment_name';$q=$pdo->prepare($sql);$q->execute($params);$grades=$q->fetchAll();$gradeCourses=[];$gradesByStudent=[];$gradeGrid=[];
        foreach($grades as $g){
            $courseKey=(string)$g['course_id'];
            if($isTeacher||$role==='student'){$gradeCourses[$courseKey]['name']=$g['code'].' · '.$g['course_name'];$gradeCourses[$courseKey]['career']=$g['career_name'];$gradeCourses[$courseKey]['items'][]=$g;}
            else{$studentKey=(string)$g['student_id'];$gradesByStudent[$studentKey]['name']=$g['student_name'];$gradesByStudent[$studentKey]['code']=$g['student_code'];$gradesByStudent[$studentKey]['career']=$g['career_name'];$gradesByStudent[$studentKey]['courses'][$courseKey]['name']=$g['code'].' · '.$g['course_name'];$gradesByStudent[$studentKey]['courses'][$courseKey]['items'][]=$g;}
        }
        if($isSystemAdmin||$isTeacher){
            $gridSql='SELECT c.id course_id,c.code,c.name course_name,s.id student_id,s.student_code,COALESCE(s.full_name,lu.full_name) student_name,g.id grade_id,g.assessment_name,g.score FROM courses c JOIN enrollments e ON e.course_id=c.id AND e.status=\'enrolled\' JOIN students s ON s.id=e.student_id LEFT JOIN users lu ON lu.id=s.user_id LEFT JOIN grades g ON g.enrollment_id=e.id JOIN careers ca ON ca.id=c.career_id';
            $gridWhere=[];$gridParams=[];
            if($isTeacher){$gridWhere[]='c.teacher_id=:teacher';$gridParams['teacher']=$user['id'];}
            if($gridWhere)$gridSql.=' WHERE '.implode(' AND ',$gridWhere);
            $gridSql.=' ORDER BY ca.name,c.code,s.student_code,g.assessment_name';$q=$pdo->prepare($gridSql);$q->execute($gridParams);
            foreach($q->fetchAll() as $g){
                $courseKey=(string)$g['course_id'];$studentKey=(string)$g['student_id'];
                if(!isset($gradeGrid[$courseKey]))$gradeGrid[$courseKey]=['id'=>(int)$g['course_id'],'label'=>$g['code'].' · '.$g['course_name'],'assessments'=>[],'students'=>[]];
                if(!isset($gradeGrid[$courseKey]['students'][$studentKey]))$gradeGrid[$courseKey]['students'][$studentKey]=['id'=>(int)$g['student_id'],'name'=>$g['student_name'],'code'=>$g['student_code'],'grades'=>[]];
                if($g['grade_id']!==null){
                    $gradeGrid[$courseKey]['assessments'][$g['assessment_name']]=true;
                    $gradeGrid[$courseKey]['students'][$studentKey]['grades'][$g['assessment_name']]=$g;
                }
            }
            foreach($gradeGrid as &$courseGrid){ksort($courseGrid['assessments'],SORT_NATURAL|SORT_FLAG_CASE);uasort($courseGrid['students'],static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));}
            unset($courseGrid);
        }
        $requestedGradeCourseId=(int)($_GET['course']??0);
        $selectedGradeCourseId=isset($gradeGrid[$requestedGradeCourseId])?$requestedGradeCourseId:(int)(array_key_first($gradeGrid)??0);
    }
    if($page==='users'){
        $users=[];$roles=[];$requests=[];$editUser=null;$approvedRequest=null;$curriculumSubjects=[];$completedSubjectSet=[];$verifiedRequirementSet=[];
        if(in_array($role,['system_admin','admin'],true))$users=$pdo->query('SELECT u.id,u.full_name,u.email,u.career_id,u.status,r.name role_name,r.label role_label,r.access_profile,c.name career_name FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN careers c ON c.id=u.career_id ORDER BY r.id,c.name,u.full_name')->fetchAll();
        if($isSystemAdmin){
            $roles=$pdo->query('SELECT r.*,(SELECT COUNT(*) FROM users u WHERE u.role_id=r.id) user_count FROM roles r ORDER BY r.id')->fetchAll();
            $id=(int)($_GET['edit']??0);if($id){$q=$pdo->prepare('SELECT u.id,u.full_name,u.email,u.career_id,u.status,r.name role_name,r.access_profile,s.id student_id,s.student_code,s.year_level student_year_level,s.status student_status FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN students s ON s.user_id=u.id WHERE u.id=:id');$q->execute(['id'=>$id]);$editUser=$q->fetch()?:null;
                if($editUser&&$editUser['access_profile']==='student'&&!empty($editUser['student_id'])){
                    $q=$pdo->prepare('SELECT subject_id FROM student_completed_subjects WHERE student_id=:id');$q->execute(['id'=>$editUser['student_id']]);$completedSubjectSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
                    $q=$pdo->prepare('SELECT subject_id FROM student_requirement_verifications WHERE student_id=:id');$q->execute(['id'=>$editUser['student_id']]);$verifiedRequirementSet=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
                }
            }
            $requestId=(int)($_GET['request']??0);if($requestId){$q=$pdo->prepare("SELECT * FROM user_requests WHERE id=:id AND status='approved'");$q->execute(['id'=>$requestId]);$approvedRequest=$q->fetch()?:null;}
            $requests=$pdo->query('SELECT r.*,u.full_name coordinator_name,c.name career_name FROM user_requests r JOIN users u ON u.id=r.coordinator_id JOIN careers c ON c.id=r.career_id ORDER BY r.created_at DESC')->fetchAll();
            $curriculumSubjects=$pdo->query("SELECT cs.id,cs.career_id,ca.name career_name,cs.subject_number,cs.code,cs.name,cs.year_level,cs.external_requirement FROM curriculum_subjects cs JOIN careers ca ON ca.id=cs.career_id WHERE ca.status='active' ORDER BY ca.name,cs.year_level,cs.subject_number")->fetchAll();
        }elseif($isCoordinator){$q=$pdo->prepare('SELECT r.*,c.name career_name FROM user_requests r JOIN careers c ON c.id=r.career_id WHERE r.coordinator_id=:id ORDER BY r.created_at DESC');$q->execute(['id'=>$user['id']]);$requests=$q->fetchAll();}
    }
} catch(Throwable $exception){error_log('EduCore page query: '.$exception->getMessage());$databaseError=true;}

$faculties=$faculties??[];
$label=(string)($roleLabels[$role]??$user['role_label']??'');$initials='';foreach(array_slice(preg_split('/\s+/',trim((string)$user['full_name']))?:[],0,2) as $part)$initials.=mb_substr($part,0,1,'UTF-8');
$nav=['dashboard'=>['Resumen','▦'],'faculties'=>['Facultades','▧'],'courses'=>['Cursos','▤'],'students'=>['Estudiantes','♙'],'enrollments'=>['Matrículas','▣'],'schedule'=>['Mi horario','▦'],'grades'=>['Calificaciones','✓'],'users'=>['Usuarios y roles','⚙']];
$flashMessage=$_SESSION['flash']??$flashMessage??null;unset($_SESSION['flash']);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($titles[$page]??'EduCore')?> · EduCore</title><link rel="stylesheet" href="style.css?v=actions-20261122"><link rel="stylesheet" href="app.css?v=enrollment-lock-20261203"></head><body><div class="app-shell"><aside class="sidebar" id="sidebar" aria-label="Navegación principal"><a class="brand" href="index.php"><span class="brand-mark">E</span><span class="brand-copy"><strong>EduCore</strong><small>ACADEMIC SUITE</small></span></a><div class="workspace-switcher"><span class="workspace-avatar">UT</span><span class="workspace-copy"><strong>Campus Central</strong><small>Periodo académico · 2026</small></span></div><div class="nav-label">ESPACIO DE TRABAJO</div><nav class="side-nav"><?php foreach($nav as $key=>[$text,$icon]):if(!in_array($key,$allowed,true))continue;?><a class="nav-link <?=$page===$key?'active':''?>" href="index.php?page=<?=e($key)?>"><span aria-hidden="true"><?=e($icon)?></span><span><?=e($text)?></span></a><?php endforeach;?></nav><div class="sidebar-bottom"><div class="help-card"><strong>Acceso protegido</strong><p>Los permisos se validan en el servidor.</p></div><div class="sidebar-user"><span class="avatar avatar-purple"><?=e($initials)?></span><span class="user-meta"><strong><?=e($user['full_name'])?></strong><small><?=e($label)?></small></span><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="logout"><button class="icon-button" type="submit" aria-label="Cerrar sesión">↪</button></form></div></div></aside><main class="main-area"><header class="topbar"><button class="mobile-nav-toggle" type="button" id="mobileNavToggle" aria-controls="sidebar" aria-expanded="false" aria-label="Abrir navegación"><span aria-hidden="true">☰</span></button><div class="breadcrumb-line"><span>EduCore</span><strong><?=e($titles[$page]??'Resumen')?></strong></div><div class="profile-compact"><span class="avatar avatar-purple"><?=e($initials)?></span><span><strong><?=e($user['full_name'])?></strong><small><?=e($label)?></small></span></div></header><div class="content-wrap">
<?php if($flashMessage):?><div class="alert alert-<?=e($flashMessage['type'])?>" role="status"><?=e($flashMessage['message'])?></div><?php endif;?><?php if($databaseError):?><div class="alert alert-error" role="alert">No se pudieron cargar algunos datos. Revisa MySQL y el registro de errores de PHP.</div><?php endif;?>
<?php if($page==='dashboard'):?><section class="welcome-row"><div><p class="eyebrow">PANEL ACADÉMICO</p><h1>Tu campus, <span>en armonía.</span></h1><p class="page-subtitle">Hola, <?=e(explode(' ',$user['full_name'])[0])?>. Este es tu resumen.</p></div><span class="role-badge"><?=e($label)?><?=!empty($user['career_name'])?' · '.e($user['career_name']):''?></span></section><div class="row g-3 stats-row"><div class="col-12 sm:col-6 lg:col-4"><article class="stat-card"><span class="stat-icon icon-mint">▤</span><p>Cursos activos</p><div class="stat-value"><?= (int)$activeCourses?></div></article></div><div class="col-12 sm:col-6 lg:col-4"><?php if($role==='student'):?><article class="stat-card academic-index-card"><span class="stat-icon icon-lilac">◎</span><p>Índice académico</p><div class="stat-value"><?= $academicIndex===null?'—':e(number_format($academicIndex,2)) ?><span> / 100</span></div><div class="stat-foot"><?= $academicIndex===null?'Aún sin notas registradas':'Promedio ponderado por créditos' ?></div></article><?php else:?><article class="stat-card"><span class="stat-icon icon-lilac">♙</span><p>Estudiantes visibles</p><div class="stat-value"><?= (int)$activeStudents?></div></article><?php endif;?></div><div class="col-12 sm:col-6 lg:col-4"><article class="stat-card"><span class="stat-icon icon-peach">✓</span><p>Notas pendientes</p><div class="stat-value"><?= (int)$pendingGrades?></div></article></div></div><div class="row g-3 dashboard-panels"><div class="col-12 lg:col-8"><article class="panel-card welcome-panel"><p class="eyebrow">ACCESO POR PERFIL</p><h2><?=e($label)?></h2><p><?= $isTeacher?'Consulta tus cursos, horarios y actualiza sus notas.':($role==='student'?'Consulta tu horario semanal y notas organizadas por materia.':($isCoordinator?'Gestiona estudiantes y cursos de '.e($user['career_name']).'.':'Consulta los módulos académicos según tu perfil.'))?></p><a class="text-action" href="index.php?page=schedule">Ver mi horario →</a></article></div><div class="col-12 lg:col-4"><article class="panel-card welcome-panel"><p class="eyebrow">CALIFICACIONES</p><h2>Por materia</h2><p><?= $role==='student'?'Cada curso muestra sus evaluaciones y notas.':'Revisa calificaciones agrupadas por estudiante y después por materia.'?></p><a class="text-action" href="index.php?page=grades">Ver calificaciones →</a></article></div></div>
<?php elseif($page==='faculties'):?>
<?php require __DIR__ . '/includes/faculties_view.php'; ?>
<?php elseif($page==='courses'):?>
<div class="page-heading"><div><p class="eyebrow">GESTIÓN ACADÉMICA</p><h1>Cursos</h1><p class="page-subtitle">Materias, docentes, horarios y cupos.</p></div><?php if($isSystemAdmin||$isCoordinator):?><a class="button-primary" href="#course-form">＋ Crear curso</a><?php endif;?></div>
<?php if($isSystemAdmin||$isCoordinator):$formCareer=(int)($editCourse['career_id']??$careerRows[0]['id']??0);?>
<article class="panel-card edit-panel" id="course-form">
    <h2><?=$editCourse?'Editar curso':'Nuevo curso'?></h2>
    <form method="post" class="form-grid app-form">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="course_save">
        <input type="hidden" name="return_page" value="courses">
        <input type="hidden" name="course_id" value="<?=(int)($editCourse['id']??0)?>">
        <?php if($isSystemAdmin):?>
        <label class="form-field"><span>Carrera</span><select name="career_id" data-career-select required><?php foreach($careerRows as $c):?><option value="<?=(int)$c['id']?>" <?=$formCareer===(int)$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach;?></select></label>
        <?php else:?>
        <input type="hidden" name="career_id" value="<?=$careerId?>">
        <label class="form-field"><span>Carrera</span><input value="<?=e($user['career_name'])?>" disabled></label>
        <?php endif;?>
        <label class="form-field"><span>Código</span><input name="code" required value="<?=e($editCourse['code']??'')?>"></label>
        <label class="form-field"><span>Materia</span><input name="name" required value="<?=e($editCourse['name']??'')?>"></label>
        <label class="form-field"><span>Jornada</span><select name="shift" required><option value="diurno" <?=($editCourse['shift']??'diurno')==='diurno'?'selected':''?>>Diurno</option><option value="nocturno" <?=($editCourse['shift']??'')==='nocturno'?'selected':''?>>Nocturno</option></select></label>
        <label class="form-field"><span>Materia del plan de estudio</span><select name="curriculum_subject_id"><option value="0">Sin asociar</option><?php foreach($curriculumSubjects as $subject):?><option value="<?=(int)$subject['id']?>" data-career-id="<?=(int)$subject['career_id']?>" <?=((int)($editCourse['curriculum_subject_id']??0)===(int)$subject['id'])?'selected':''?>><?=e($subject['career_name'])?> · Año <?=(int)$subject['year_level']?> · <?=e($subject['code'])?> · <?=e($subject['name'])?></option><?php endforeach;?></select></label>
        <label class="form-field"><span>Docente</span><select name="teacher_id" required><option value="">Seleccionar</option><?php foreach($teachers as $t):?><option value="<?=(int)$t['id']?>" data-career-id="<?=(int)$t['career_id']?>" <?=((int)($editCourse['teacher_id']??0)===(int)$t['id'])?'selected':''?>><?=e($t['full_name'])?></option><?php endforeach;?></select><small class="form-hint">Crea o solicita docentes en <a href="index.php?page=users<?=$isSystemAdmin?'#user-form':''?>">Usuarios y roles</a>. Solo aparecen docentes activos de la carrera seleccionada.</small></label>
        <label class="form-field"><span>Créditos</span><input type="number" name="credits" min="1" max="10" value="<?=(int)($editCourse['credits']??3)?>"></label>
        <label class="form-field"><span>Cupo</span><input type="number" name="capacity" min="1" max="50" value="<?=min(50,(int)($editCourse['capacity']??30))?>"></label>
        <label class="form-field"><span>Estado</span><select name="status"><option value="active">Activo</option><option value="inactive" <?=($editCourse['status']??'')==='inactive'?'selected':''?>>Inactivo</option></select></label>
        <div class="form-actions"><button class="button-primary" type="submit">Guardar curso</button></div>
    </form>
</article><?php endif;?>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Catálogo de materias</h2><p><?=count($courses)?> cursos</p></div><label class="table-search"><input type="search" placeholder="Buscar materia" data-table-filter="courses"></label></div><div class="table-responsive"><table class="data-table"><thead><tr><th>MATERIA</th><th>CARRERA</th><th>JORNADA</th><th>DOCENTE</th><th>INSCRITOS</th><th>HORARIO</th><?php if($isSystemAdmin||$isCoordinator):?><th>ACCIONES</th><?php endif;?></tr></thead><tbody><?php foreach($courses as $c):?><tr data-search-row="courses"><td><strong><?=e($c['code'])?> · <?=e($c['name'])?></strong></td><td><?=e($c['career_name'])?></td><td><?=e(ucfirst($c['shift']))?></td><td><?=e($c['teacher_name'])?></td><td><?= (int)$c['enrolled']?> / <?= min(50,(int)$c['capacity'])?></td><td><a href="index.php?page=schedule">Ver horario</a></td><?php if($isSystemAdmin||$isCoordinator):?><td><a class="row-action" href="index.php?page=courses&amp;edit=<?=(int)$c['id']?>#course-form">Editar</a><form method="post" data-confirm="¿Eliminar este curso?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="course_delete"><input type="hidden" name="return_page" value="courses"><input type="hidden" name="course_id" value="<?=(int)$c['id']?>"><button class="row-action danger" type="submit">Eliminar</button></form></td><?php endif;?></tr><?php endforeach;?></tbody></table></div></article>
<?php elseif($page==='students'):?>
<div class="page-heading"><div><p class="eyebrow">COMUNIDAD EDUCORE</p><h1>Estudiantes</h1><p class="page-subtitle">Ficha académica y requisitos curriculares.</p></div></div>
<?php if($isSystemAdmin||$isCoordinator):$formCareer=$isCoordinator?$careerId:(int)($editStudent['career_id']??$careerRows[0]['id']??0);$studentFieldCareer=$formCareer;$studentFieldYear=(int)($editStudent['year_level']??1);$studentFieldStatus=(string)($editStudent['status']??'active');$studentFieldHidden=false;$hasStudentAccount=!empty($editStudent['user_id']);?>
<article class="panel-card edit-panel" id="student-form">
    <h2><?=$editStudent?'Editar estudiante':'Registrar estudiante'?></h2>
    <form method="post" class="form-grid app-form">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="student_save">
        <input type="hidden" name="return_page" value="students">
        <input type="hidden" name="student_id" value="<?=(int)($editStudent['id']??0)?>">
        <?php if($isSystemAdmin):?>
        <label class="form-field"><span>Carrera</span><select name="career_id" data-career-select><?php foreach($careerRows as $c):?><option value="<?=(int)$c['id']?>" <?=$formCareer===(int)$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach;?></select></label>
        <?php else:?>
        <input type="hidden" name="career_id" value="<?=$careerId?>">
        <label class="form-field"><span>Carrera</span><input value="<?=e($user['career_name'])?>" disabled></label>
        <?php endif;?>
        <label class="form-field"><span>Nombre</span><input name="full_name" maxlength="120" required value="<?=e($editStudent['full_name']??'')?>"></label>
        <label class="form-field"><span>Correo</span><input type="email" name="email" maxlength="190" required value="<?=e($editStudent['email']??'')?>"></label>
        <label class="form-field">
            <span><?=$hasStudentAccount?'Nueva contraseña (opcional)':'Contraseña temporal'?></span>
            <input type="password" name="password" minlength="10" <?=$hasStudentAccount?'':'required'?> autocomplete="new-password" data-password-policy-input data-password-policy-optional="<?=$hasStudentAccount?'true':'false'?>">
            <?php $passwordPolicyOptional=$hasStudentAccount; require __DIR__ . '/includes/password_policy_view.php'; ?>
        </label>
        <label class="form-field"><span>Código de estudiante (automático)</span><input value="<?=e($editStudent['student_code']??'Se generará al guardar')?>" disabled></label>
        <?php require __DIR__ . '/includes/student_profile_fields.php'; ?>
        <div class="form-actions"><button class="button-primary" type="submit">Guardar estudiante</button></div>
    </form>
</article><?php endif;?>
<article class="panel-card catalog-panel"><div class="catalog-toolbar"><div class="catalog-title"><h2>Directorio estudiantil</h2><p><?=count($students)?> estudiantes</p></div><label class="table-search"><input type="search" placeholder="Buscar estudiante" data-table-filter="students"></label></div><div class="table-responsive"><table class="data-table"><thead><tr><th>ESTUDIANTE</th><th>CARRERA</th><th>MATERIAS</th><th>ESTADO</th><?php if($isSystemAdmin||$isCoordinator):?><th>ACCIONES</th><?php endif;?></tr></thead><tbody><?php foreach($students as $s):?><tr data-search-row="students"><td><strong><?=e($s['full_name'])?></strong><small class="table-subline"><?=e($s['student_code'])?> · <?=e($s['email'])?></small></td><td><?=e($s['career_name'])?></td><td><?=(int)$s['course_count']?></td><td><?=e($s['status'])?></td><?php if($isSystemAdmin||$isCoordinator):?><td><a href="index.php?page=students&amp;edit=<?=(int)$s['id']?>#student-form">Editar</a><form method="post" data-confirm="¿Eliminar este estudiante?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="student_delete"><input type="hidden" name="return_page" value="students"><input type="hidden" name="student_id" value="<?=(int)$s['id']?>"><button class="row-action danger" type="submit">Eliminar</button></form></td><?php endif;?></tr><?php endforeach;?></tbody></table></div></article>
<?php elseif($page==='enrollments'):?>
<?php require __DIR__ . '/includes/enrollments_view.php'; ?>
<?php elseif($page==='schedule'):$days=[1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'];?>
<div class="page-heading"><div><p class="eyebrow">PLANIFICACIÓN ACADÉMICA</p><h1><?= $role==='student'?'Mi horario':($isTeacher?'Mis clases':'Horario académico')?></h1><p class="page-subtitle"><?= $role==='student'?'Tus materias matriculadas, agrupadas por día y jornada.':($isTeacher?'Tus cursos asignados.':'Horario según tu ámbito de acceso.')?></p></div><span class="role-badge"><?=count($scheduleRows)?> clases</span></div>
<?php foreach($days as $day=>$dayName):$classes=array_values(array_filter($scheduleRows,static fn($r)=>(int)$r['weekday']===$day));if(!$classes)continue;?><section class="panel-card schedule-day"><div class="schedule-day-heading"><span class="schedule-day-number"><?=count($classes)?></span><div><h2><?=e($dayName)?></h2><p><?=count($classes)===1?'1 clase':count($classes).' clases'?></p></div></div><div class="schedule-cards"><?php foreach($classes as $c):?><article class="schedule-class"><div class="schedule-time"><strong><?=e(substr($c['starts_at'],0,5))?></strong><span><?=e(substr($c['ends_at'],0,5))?></span></div><div class="schedule-class-main"><span class="course-code-chip"><?=e($c['code'])?> · <?=e(ucfirst($c['course_shift']))?></span><h3><?=e($c['course_name'])?></h3><div class="schedule-details"><span><?=e($c['classroom'])?></span><?php if($role==='student'):?><span>Docente: <?=e($c['teacher_name'])?></span><?php elseif(!$isTeacher):?><span><?=e($c['career_name'])?></span><?php endif;?></div></div><a class="schedule-grade-link" href="index.php?page=grades">Ver calificaciones →</a></article><?php endforeach;?></div></section><?php endforeach;?><?php if(!$scheduleRows):?><article class="panel-card empty-state">No hay clases programadas para este perfil.</article><?php endif;?>
<?php elseif($page==='grades'):?>
<?php if($isSystemAdmin||$isTeacher):?>
<?php require __DIR__ . '/includes/grades_editor_view.php'; ?>
<?php else:$personal=$role==='student';?>
<div class="page-heading"><div><p class="eyebrow">SEGUIMIENTO ACADÉMICO</p><h1>Calificaciones</h1><p class="page-subtitle"><?=$personal?($isTeacher?'Tus materias y notas de estudiantes.':'Tus notas, organizadas por materia.'):'Primero selecciona un estudiante; dentro encontrarás sus materias.'?></p></div><span class="role-badge"><?=count($grades)?> evaluaciones</span></div><div class="grades-toolbar"><label class="table-search"><span>⌕</span><input type="search" placeholder="<?=$personal?'Buscar materia':'Buscar estudiante o materia'?>" data-table-filter="grades" aria-label="Buscar calificaciones"></label><span class="grades-scale">Escala de 0 a 100</span></div>
<?php if($personal):?><div class="grade-course-list"><?php foreach($gradeCourses as $group):$items=$group['items'];$complete=count(array_filter($items,static fn($g)=>$g['score']!==null));?><details class="panel-card grade-course" data-search-row="grades" open><summary class="grade-course-summary"><span class="subject-mark">▤</span><span class="grade-course-title"><strong><?=e($group['name'])?></strong><small><?=e($group['career'])?> · <?=$complete?> de <?=count($items)?> notas registradas</small></span><span class="grade-course-toggle">⌄</span></summary><div class="grade-assessments"><?php foreach($items as $g):?><div class="grade-assessment"><div><strong><?=e($g['assessment_name'])?></strong><small><?=$isTeacher?e($g['student_name'].' · '.$g['student_code']):'Resultado de evaluación'?></small></div><div class="grade-assessment-value"><?php if($isTeacher):?><form method="post" class="grade-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="grade_save"><input type="hidden" name="return_page" value="grades"><input type="hidden" name="grade_id" value="<?=(int)$g['grade_id']?>"><input aria-label="Nota de <?=e($g['student_name'])?>" type="number" name="score" min="0" max="100" step="0.01" value="<?=$g['score']===null?'':e($g['score'])?>" placeholder="Pendiente"><button class="button-primary button-small" type="submit">Guardar</button></form><?php elseif($g['score']===null):?><span class="status-pill status-pending"><i></i>Pendiente</span><?php else:?><strong class="grade-score"><?=e(number_format((float)$g['score'],2))?><small> / 100</small></strong><?php endif;?></div></div><?php endforeach;?></div></details><?php endforeach;?></div>
<?php else:?><div class="grade-student-list"><?php foreach($gradesByStudent as $student):?><details class="panel-card grade-student" data-search-row="grades"><summary class="grade-student-summary"><span class="avatar avatar-teal"><?=e(mb_substr($student['name'],0,1,'UTF-8'))?></span><span class="grade-course-title"><strong><?=e($student['name'])?></strong><small><?=e($student['code'])?> · <?=e($student['career'])?> · <?=count($student['courses'])?> materias</small></span><span class="grade-course-toggle">⌄</span></summary><div class="grade-student-courses"><?php foreach($student['courses'] as $course):?><details class="grade-subject" open><summary><span><strong><?=e($course['name'])?></strong><small><?=count($course['items'])?> evaluaciones</small></span><span class="grade-course-toggle">⌄</span></summary><div class="grade-assessments"><?php foreach($course['items'] as $g):?><div class="grade-assessment"><div><strong><?=e($g['assessment_name'])?></strong><small><?=$g['score']===null?'Aún no calificada':'Calificación registrada'?></small></div><div class="grade-assessment-value"><?php if($isSystemAdmin):?><form method="post" class="grade-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="grade_save"><input type="hidden" name="return_page" value="grades"><input type="hidden" name="grade_id" value="<?=(int)$g['grade_id']?>"><input aria-label="Nota para <?=e($student['name'])?>" type="number" name="score" min="0" max="100" step="0.01" value="<?=$g['score']===null?'':e($g['score'])?>" placeholder="Pendiente"><button class="button-primary button-small" type="submit">Guardar</button></form><?php elseif($g['score']===null):?><span class="status-pill status-pending"><i></i>Pendiente</span><?php else:?><strong class="grade-score"><?=e(number_format((float)$g['score'],2))?><small> / 100</small></strong><?php endif;?></div></div><?php endforeach;?></div></details><?php endforeach;?></div></details><?php endforeach;?></div><?php endif;?><?php if(!$grades):?><article class="panel-card empty-state">No hay calificaciones para este perfil.</article><?php endif;?>
<?php endif;?>
<?php elseif($page==='users'):?>
<?php require __DIR__ . '/includes/users_view.php'; ?>
<?php endif;?>
<footer class="app-footer"><span>© 2026 EduCore · Gestión académica</span><span>Permisos validados en servidor</span></footer></div></main></div><script src="app.js?v=password-policy-20261203" defer></script></body></html>
