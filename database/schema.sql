-- EduCore · Esquema y datos de demostración (MySQL 8.0+ / MariaDB 10.4+)
-- Importar este archivo desde phpMyAdmin o: mysql -u root -p < database/schema.sql
CREATE DATABASE IF NOT EXISTS educore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE educore;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs, user_requests, login_attempts, grades, schedules, student_enrollment_periods, enrollments, courses, student_requirement_verifications, student_completed_subjects, curriculum_prerequisites, enrollment_period_settings, students, users, roles, careers, faculties, curriculum_subjects;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE faculties (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  code VARCHAR(20) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE careers (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  faculty_id SMALLINT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL UNIQUE,
  code VARCHAR(20) NOT NULL UNIQUE,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_careers_faculty FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE SET NULL,
  INDEX idx_careers_faculty (faculty_id)
) ENGINE=InnoDB;

CREATE TABLE curriculum_subjects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  career_id SMALLINT UNSIGNED NOT NULL,
  subject_number SMALLINT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(160) NOT NULL,
  credits TINYINT UNSIGNED NOT NULL DEFAULT 0,
  year_level TINYINT UNSIGNED NOT NULL,
  period_label VARCHAR(60) NOT NULL,
  minimum_year_level TINYINT UNSIGNED NULL,
  external_requirement VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculum_subjects_career FOREIGN KEY (career_id) REFERENCES careers(id) ON DELETE CASCADE,
  UNIQUE KEY uq_curriculum_subject_number (career_id, subject_number),
  INDEX idx_curriculum_subject_code (career_id, code),
  INDEX idx_curriculum_subject_year (career_id, year_level, subject_number)
) ENGINE=InnoDB;

CREATE TABLE curriculum_prerequisites (
  subject_id INT UNSIGNED NOT NULL,
  prerequisite_subject_id INT UNSIGNED NOT NULL,
  requirement_type ENUM('prerequisite','corequisite') NOT NULL DEFAULT 'prerequisite',
  PRIMARY KEY (subject_id, prerequisite_subject_id),
  CONSTRAINT fk_curriculum_prerequisites_subject FOREIGN KEY (subject_id) REFERENCES curriculum_subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_curriculum_prerequisites_requirement FOREIGN KEY (prerequisite_subject_id) REFERENCES curriculum_subjects(id) ON DELETE CASCADE,
  CONSTRAINT chk_curriculum_prerequisite_not_self CHECK (subject_id <> prerequisite_subject_id),
  INDEX idx_curriculum_prerequisites_requirement (prerequisite_subject_id)
) ENGINE=InnoDB;

CREATE TABLE roles (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(80) NOT NULL,
  description VARCHAR(255) NOT NULL,
  access_profile VARCHAR(40) NOT NULL DEFAULT 'admin'
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id TINYINT UNSIGNED NOT NULL,
  career_id SMALLINT UNSIGNED NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
  CONSTRAINT fk_users_career FOREIGN KEY (career_id) REFERENCES careers(id) ON DELETE SET NULL,
  INDEX idx_users_name (full_name),
  INDEX idx_users_role_career (role_id, career_id),
  INDEX idx_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE enrollment_period_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  is_open TINYINT(1) NOT NULL DEFAULT 0,
  period_number INT UNSIGNED NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_enrollment_period_settings_singleton CHECK (id = 1),
  CONSTRAINT fk_enrollment_period_settings_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO enrollment_period_settings (id, is_open) VALUES (1, 0);

CREATE TABLE students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL UNIQUE,
  career_id SMALLINT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL,
  student_code VARCHAR(30) NOT NULL UNIQUE,
  year_level TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('active','inactive','graduated') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_students_career FOREIGN KEY (career_id) REFERENCES careers(id),
  INDEX idx_students_career (career_id),
  INDEX idx_students_name (full_name),
  INDEX idx_students_email (email),
  INDEX idx_students_status (status)
) ENGINE=InnoDB;

CREATE TABLE student_enrollment_periods (
  student_id INT UNSIGNED NOT NULL,
  period_number INT UNSIGNED NOT NULL,
  confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, period_number),
  CONSTRAINT fk_student_enrollment_periods_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_completed_subjects (
  student_id INT UNSIGNED NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  completed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  recorded_by INT UNSIGNED NULL,
  PRIMARY KEY (student_id, subject_id),
  CONSTRAINT fk_student_completed_subjects_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_student_completed_subjects_subject FOREIGN KEY (subject_id) REFERENCES curriculum_subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_student_completed_subjects_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_student_completed_subjects_subject (subject_id)
) ENGINE=InnoDB;

CREATE TABLE student_requirement_verifications (
  student_id INT UNSIGNED NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  verified_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verified_by INT UNSIGNED NULL,
  PRIMARY KEY (student_id, subject_id),
  CONSTRAINT fk_student_requirement_verifications_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_student_requirement_verifications_subject FOREIGN KEY (subject_id) REFERENCES curriculum_subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_student_requirement_verifications_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  career_id SMALLINT UNSIGNED NOT NULL,
  curriculum_subject_id INT UNSIGNED NULL,
  teacher_id INT UNSIGNED NOT NULL,
  code VARCHAR(24) NOT NULL UNIQUE,
  name VARCHAR(140) NOT NULL,
  shift ENUM('diurno','nocturno') NOT NULL DEFAULT 'diurno',
  credits TINYINT UNSIGNED NOT NULL DEFAULT 3,
  capacity SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_courses_career FOREIGN KEY (career_id) REFERENCES careers(id),
  CONSTRAINT fk_courses_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(id) ON DELETE SET NULL,
  CONSTRAINT fk_courses_teacher FOREIGN KEY (teacher_id) REFERENCES users(id),
  CONSTRAINT chk_courses_capacity_max CHECK (capacity <= 50),
  INDEX idx_courses_curriculum_subject (curriculum_subject_id),
  INDEX idx_courses_career (career_id),
  INDEX idx_courses_teacher (teacher_id),
  INDEX idx_courses_name (name),
  INDEX idx_courses_status (status)
) ENGINE=InnoDB;

CREATE TABLE enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  status ENUM('enrolled','withdrawn','completed') NOT NULL DEFAULT 'enrolled',
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_enrollments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_enrollments_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  UNIQUE KEY uq_enrollment_student_course (student_id, course_id),
  INDEX idx_enrollments_course_status (course_id, status),
  INDEX idx_enrollments_student_status (student_id, status)
) ENGINE=InnoDB;

CREATE TABLE schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '1=Lunes ... 7=Domingo',
  starts_at TIME NOT NULL,
  ends_at TIME NOT NULL,
  classroom VARCHAR(80) NOT NULL,
  CONSTRAINT fk_schedules_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  UNIQUE KEY uq_course_schedule (course_id, weekday, starts_at),
  INDEX idx_schedule_day_time (weekday, starts_at)
) ENGINE=InnoDB;

CREATE TABLE grades (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  assessment_name VARCHAR(80) NOT NULL,
  score DECIMAL(5,2) NULL,
  updated_by INT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_grades_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_grade_range CHECK (score >= 0 AND score <= 100),
  UNIQUE KEY uq_grade_assessment (enrollment_id, assessment_name),
  INDEX idx_grades_updated (updated_at)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_email_time (email, attempted_at),
  INDEX idx_login_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE user_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coordinator_id INT UNSIGNED NOT NULL,
  career_id SMALLINT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  requested_role ENUM('teacher','student') NOT NULL,
  message VARCHAR(500) NULL,
  status ENUM('pending','approved','rejected','fulfilled') NOT NULL DEFAULT 'pending',
  reviewed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  CONSTRAINT fk_user_requests_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_requests_career FOREIGN KEY (career_id) REFERENCES careers(id),
  CONSTRAINT fk_user_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_user_requests_status_time (status, created_at),
  INDEX idx_user_requests_coordinator (coordinator_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  details VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_user_time (user_id, created_at),
  INDEX idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB;

INSERT INTO roles (name, label, description, access_profile) VALUES
('system_admin', 'Administrador de Sistema', 'Acceso total a usuarios, carreras, cursos, matrículas y notas.', 'system_admin'),
('admin', 'Secretaria', 'Acceso de solo lectura a la información institucional.', 'admin'),
('career_coordinator', 'Coordinador de Carrera', 'Gestiona estudiantes y cursos de su carrera asignada.', 'career_coordinator'),
('teacher', 'Docente', 'Consulta sus cursos y modifica notas de sus propios estudiantes.', 'teacher'),
('student', 'Estudiante', 'Consulta sus cursos, horarios y calificaciones.', 'student');

INSERT INTO faculties (name, code) VALUES
('Facultad de Sistemas y Computación', 'FSC'),
('Facultad de Ingeniería Civil', 'FIC');

INSERT INTO careers (faculty_id, name, code) VALUES
((SELECT id FROM faculties WHERE code='FSC'), 'Ingeniería de Software', 'ISW'),
((SELECT id FROM faculties WHERE code='FSC'), 'Ingeniería de Sistemas', 'ISC'),
((SELECT id FROM faculties WHERE code='FIC'), 'Ingeniería Civil', 'ICV'),
((SELECT id FROM faculties WHERE code='FIC'), 'Licenciatura en Saneamiento y Ambiente', 'TSA');


-- Study-plan subjects and requirements grouped by career and year.
INSERT IGNORE INTO curriculum_subjects
  (career_id, subject_number, code, name, credits, year_level, period_label, minimum_year_level, external_requirement)
VALUES
((SELECT id FROM careers WHERE code='ISC'), 1, '0030', 'PRE-CALCULO', 3, 1, 'I AÑO VERANO', NULL, 'APROBAR PROG. PRE-UNIVERSITARIO'),
((SELECT id FROM careers WHERE code='ISC'), 2, '0032', 'COMPETENCIAS ACADEMICAS Y PROF.', 0, 1, 'I AÑO VERANO', NULL, 'APROBAR PROG. PRE-UNIVERSITARIO'),
((SELECT id FROM careers WHERE code='ISC'), 3, '7715', 'FUNDAMENTOS DE INFORMATICA', 4, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 4, '7987', 'CALCULO I', 5, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 5, '7788', 'INGLES CIENTIFICO I', 3, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 6, '7979', 'DIBUJO LINEAL Y GEOMETRIA DESCRIPTIVA', 4, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 7, '7710', 'PROGRAM DE COMPUTADORAS I', 4, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 8, '7717', 'INTRODUCCION A LA ING. DE SIST. COMP.', 3, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 9, '7718', 'ESTRUCT DE DATOS Y ALGORIT I', 4, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 10, '7988', 'CALCULO II', 5, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 11, '7168', 'INGLES CIENTIFICO II', 3, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 12, '8319', 'FISICA I (MECANICA)', 5, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 13, '7763', 'PROGRAMACION DE COMP. II', 4, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 14, '7766', 'PROGRAM DE COMPUTADORAS III', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 15, '0709', 'ECUACIONES DIFERENCIALES ORDINARIAS', 5, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 16, '8320', 'FISICA II (ELECTRIC. Y MAGNET.)', 5, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 17, '7156', 'EST. DE DATOS Y ALGORITMOS II', 3, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 18, '2375', 'REDACCION DE INFORMES TECNICOS', 3, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 19, '8322', 'CALCULO III', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 20, '7722', 'METODOS NUMERICOS PARA ING.', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 21, '7720', 'CONTABILIDAD GENERAL', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 22, '8321', 'MATEMATICA SUPERIORES PARA ING', 5, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 23, '7179', 'CIRCUITOS ELECTRICOS', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 24, '7724', 'MECANICA', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, 'Requisito externo: 7108'),
((SELECT id FROM careers WHERE code='ISC'), 25, '7771', 'PROGRAM DE COMPUTADORAS V', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 26, '4868', 'ANALISIS Y DISEÑO DE SISTEMA I', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 27, '7726', 'INVESTIGACION DE OPERACIONES I', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 28, '0764', 'SOCIOLOGIA', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 29, '7727', 'ESTADISTICA', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, 'Requisito externo: 2422'),
((SELECT id FROM careers WHERE code='ISC'), 30, '4425', 'CIRCUITOS LOGICOS', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 31, '7728', 'CIENCIAS TERMOFLUIDICAS', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 32, '4872', 'ANALISIS Y DIS. DE SISTEMAS II', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 33, '7729', 'ADMON DE CENTROS INFORMATICOS', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 34, '7730', 'PROBABILIDAD', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 35, '7774', 'ECONOMIA', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 36, '7731', 'INVESTIGACION DE OPERACIONES II', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 37, '7732', 'ORGANIZ Y ARQUIT DE COMPUT I', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 38, '7153', 'SISTEMAS OPERATIVOS I', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 39, '7733', 'SISTEMAS DINAMICOS', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 40, '7103', 'TEORIA DE OPTIMIZACION', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 41, '7734', 'ORG Y ARQUIT DE COMPUT II', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 42, '7735', 'DECISIONES FINANCIERAS', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 43, '7736', 'AUDITORIA DE SIST AUTOMATIZADOS', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 44, '7737', 'SIMULACION DE SISTEMAS', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 45, '7154', 'SISTEMAS OPERATIVOS II', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 46, '7738', 'SISTEMAS DE INFORMAC GERENCIAL', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 47, '7739', 'BASES DE DATOS I', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 48, '7740', 'COMUNICACION DE DATOS I', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 49, '7226', 'ADMON. DE RECURSOS HUMANOS', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 50, '7742', 'METODOLOG DE INVESTIGACION', 3, 4, 'IV AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 51, '4361', 'INGENIERIA ECONOMICA I', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 52, '7750', 'COMPUTACION I', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 53, '7751', 'DISEÑO DE COMPUTADORAS', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 54, '7752', 'COMUNICACION DE DATOS II', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 55, '7745', 'DERECHO', 4, 5, 'V AÑO PRIMER SEMESTRE', 5, NULL),
((SELECT id FROM careers WHERE code='ISC'), 56, '7716', 'TRABAJO DE GRADUACION', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 57, '7754', 'GRAFICAS POR COMPUTADORAS', 3, 5, 'V AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 58, '7755', 'COMPUTACION II', 4, 5, 'V AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 59, '7756', 'COMPUTACION III', 4, 5, 'V AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 60, '7749', 'ETICA PROFESIONAL', 2, 5, 'V AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISC'), 61, '7719', 'TRABAJO DE GRADUACION', 3, 5, 'V AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 1, '7987', 'CÁLCULO I', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 2, '8319', 'FÍSICA I (MECÁNICA)', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 3, '1547', 'QUÍMICA I', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 4, '8355', 'INGLÉS I', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 5, '1548', 'DIBUJO I', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 6, '0741', 'DESARROLLO LÓGICO Y ALGORÍTMOS', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 7, '8360', 'COMUNICACIÓN ORAL Y ESCRITA', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 8, '1403', 'GEOGRAFÍA DE PANAMÁ', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 9, '7988', 'CÁLCULO II', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 10, '8322', 'CÁLCULO III', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 11, '8320', 'FÍSICA II (ELECTRICIDAD Y MAGNETISMO)', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 12, '8403', 'INGLES II', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 13, '0709', 'ECUACIONES DIFERENCIALES ORDINARIAS', 5, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 14, '8353', 'TECNOLOGÍA DE INFORMACIÓN Y COMUNICAC.', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 15, '1563', 'ESTADÍSTICA APLICADA', 3, 2, 'II AÑO PRIMER SEMESTRE', 2, NULL),
((SELECT id FROM careers WHERE code='ISW'), 16, '1576', 'INGENIERÍA DE SOFTWARE', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 17, '1564', 'LENGUAJE DE PROGRAMACIÓN I', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 18, '1566', 'ESTRUCTURAS DISCRETAS', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 19, '8321', 'MATEMÁTICA SUPERIORES PARA ING', 5, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 20, '1567', 'SISTEMAS COLABORATIVOS', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 21, '0638', 'MÉTODOS NUMÉRICOS PARA INGENIERÍA', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 22, '8528', 'ESTRUCTURA DE DATOS', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 23, '1569', 'LENGUAJE DE PROGRAMACIÓN II', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 24, '1577', 'INGENIERÍA DE REQUISITOS', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 25, '0856', 'BASE DE DATOS I', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 26, '0849', 'INTERACCIÓN HUMANO COMPUTADOR', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 27, '1572', 'LENGUAJE DE PROGRAMACIÓN III', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 28, '0687', 'ORG. Y ARQUITECTURA DE COMPUTADORA', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 29, '1407', 'HISTORIA DE PANAMÁ', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 30, '1568', 'PROBABILIDAD APLICADA', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 31, '8399', 'BASE DE DATOS II', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 32, '0685', 'ARQUITECTURA Y DISEÑO DEL SOFTWARE', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 33, '1573', 'LENGUAJE DE PROGRAMACIÓN IV', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 34, '8543', 'INGENIERIA ECONOMICA', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 35, '0692', 'CALIDAD DE SOFTWARE', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 36, '1197', 'INTELIGENCIA ARTIFICIAL', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 37, '0696', 'MANTENIMIENTO Y PRUEBAS DE SOFTWARE', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 38, '8462', 'LENGUAJES FORMALES, AUTOMATAS Y COMPIL.', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 39, '0689', 'SISTEMAS OPERATIVOS', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 40, '0754', 'ANIMACIÓN DIGITAL Y VIDEO JUEGOS', 3, 4, 'IV AÑO PRIMER SEMESTRE', 4, NULL),
((SELECT id FROM careers WHERE code='ISW'), 41, '8469', 'GERENCIA DE PROYECTOS INFORMÁTICOS', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 42, '8623', 'METODOLOGÍA DE LA INVESTIGACIÓN', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 43, '3055', 'FORMACIÓN DE EMPRENDEDORES', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', 4, NULL),
((SELECT id FROM careers WHERE code='ISW'), 44, '0761', 'REDES INFORMÁTICAS', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 45, '0698', 'GESTIÓN DE LA INFORMACIÓN', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 46, '1549', 'AMBIENTE Y SOSTENIBILIDAD', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 47, '0756', 'TÓPICOS ESPECIALES I', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', 4, NULL),
((SELECT id FROM careers WHERE code='ISW'), 48, '8467', 'TRABAJO DE GRADUACION I', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', 4, NULL),
((SELECT id FROM careers WHERE code='ISW'), 49, '1575', 'PRÁCTICA LABORAL', 3, 4, 'IV AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 50, '0705', 'APLICACIONES PARA AMBIENTES DISTRIBUIDOS', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 51, '1494', 'SISTEMAS DE INFORMACIÓN GERENCIAL', 4, 5, 'V AÑO PRIMER SEMESTRE', 5, NULL),
((SELECT id FROM careers WHERE code='ISW'), 52, '0837', 'SEGURIDAD INFORMÁTICA', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ISW'), 53, '0740', 'POLÍTICA Y LEGISLACIÓN INFORMÁTICA', 3, 5, 'V AÑO PRIMER SEMESTRE', 5, NULL),
((SELECT id FROM careers WHERE code='ISW'), 54, '0760', 'TÓPICOS ESPECIALES II', 3, 5, 'V AÑO PRIMER SEMESTRE', 5, NULL),
((SELECT id FROM careers WHERE code='ISW'), 55, '8473', 'TRABAJO DE GRADUACION II', 3, 5, 'V AÑO PRIMER SEMESTRE', 5, NULL),
((SELECT id FROM careers WHERE code='ICV'), 1, '8360', 'COMUNICACIÓN ORAL Y ESCRITA', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 2, '8355', 'INGLÉS I', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 3, '7987', 'CÁLCULO I', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 4, '1547', 'QUÍMICA I', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 5, '8319', 'FÍSICA I (MECÁNICA)', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 6, '1403', 'GEOGRAFÍA DE PANAMÁ', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 7, '8403', 'INGLES II', 3, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 8, '1548', 'DIBUJO I', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 9, '7988', 'CÁLCULO II', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 10, '8322', 'CÁLCULO III', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 11, '0741', 'DESARROLLO LÓGICO Y ALGORÍTMOS', 4, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 12, '8320', 'FÍSICA II (ELECTRICIDAD Y MAGNETISMO)', 5, 1, 'I AÑO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 13, '1407', 'HISTORIA DE PANAMÁ', 3, 1, 'I AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 14, '8030', 'SISTEMAS CONTABLES', 3, 1, 'I AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 15, '1549', 'AMBIENTE Y SOSTENIBILIDAD', 3, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 16, '1579', 'TOPOGRAFÍA', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 17, '1580', 'MÉTODOS MATEMÁTICOS PARA INGENIERÍA I', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 18, '8001', 'ESTÁTICA', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 19, '1680', 'PROGRAMACIÓN', 3, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 20, '0071', 'MÉTODOS ESTADÍSTICOS EN INGENIERÍA', 3, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 21, '1681', 'MODELADO ASISTIDO POR COMPUTADORA', 3, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 22, '7982', 'PRINCIPIOS DE ECONOMÍA', 3, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 23, '1582', 'MÉTODOS MATEMÁTICOS PARA INGENIERÍA II', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 24, '8007', 'DINÁMICA', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 25, '1583', 'MECÁNICA DE CUERPOS DEFORMABLES I', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 26, '3067', 'ÉTICA PROFESIONAL', 2, 2, 'II AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 27, '1584', 'PRÁCTICA DE CAMPO', 3, 2, 'II AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 28, '1585', 'MECÁNICA DE CUERPOS DEFORMABLES II', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 29, '8013', 'MECANICA DE FLUIDOS', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 30, '1586', 'ESTRUCTURAS I', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 31, '1682', 'GEOLOGÍA APLICADA A OBRAS CIVILES', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 32, '8623', 'METODOLOGÍA DE LA INVESTIGACIÓN', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 33, '8329', 'ELEMENTOS DE GEOMATICA', 4, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 34, '1588', 'ESTRUCTURAS II', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 35, '1589', 'HORMIGÓN I', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 36, '8020', 'HIDRAULICA', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 37, '8016', 'MATERIALES DE CONSTR. Y NORM.DE ENSAYO', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 38, '8744', 'EVALUACION DE PROYECTOS DE OBRAS CIVILES', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 39, '1590', 'INTRODUCCIÓN A LAS HERRAMIENTAS SIG', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 40, '0074', 'INST. ELÉCTRICAS Y MEC. EN OBRAS CIVILES', 3, 3, 'III AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 41, '8039', 'MEDICIONES HIDROLOGICAS Y AMBIENTALES', 2, 3, 'III AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 42, '0075', 'MODELACIÓN DE ESTRUCTURAS', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 43, '1591', 'ESTRUCTURAS METÁLICAS', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 44, '8026', 'HIDROLOGIA', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 45, '1592', 'INGENIERÍA EN TRANSPORTE I', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 46, '8028', 'MECÁNICA DE SUELOS', 4, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 47, '0676', 'MATERIA ELECTIVA', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 48, '1593', 'HORMIGÓN II', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 49, '8032', 'SUMINISTRO Y RECOLECCION DE AGUAS', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 50, '1594', 'INGENIERÍA DE TRANSPORTE II', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 51, '1182', 'MÉTODOS Y COSTOS DE CONSTRUCCIÓN', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 52, '1595', 'INGENIERÍA GEOTÉCNICA', 4, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 53, '0676', 'MATERIA ELECTIVA', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 54, '1596', 'SEGURIDAD DE LA CONSTRUCCIÓN', 3, 4, 'IV AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 55, '8051', 'LEGISLACION DE TRABAJO', 3, 4, 'IV AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 56, '8046', 'TRABAJO DE GRADUACION I', 3, 4, 'IV AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 57, '1597', 'TRATAMIENTO DE AGUAS Y AGUAS RESIDUALES', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 58, '1183', 'PLANEAMIENTO Y CONTROL DE PROYECTOS', 4, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 59, '1598', 'EVALUACIÓN DE IMPACTO AMBIENTAL', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 60, '0077', 'CONTROL DE CALIDAD EN OBRAS CIVILES', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 61, '0676', 'MATERIA ELECTIVA', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 62, '0676', 'MATERIA ELECTIVA', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='ICV'), 63, '8053', 'TRABAJO DE GRADUACION II', 3, 5, 'V AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 1, '8054', 'MATEMÁTICA I', 5, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 2, '8355', 'INGLÉS I', 3, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 3, '1403', 'GEOGRAFÍA DE PANAMÁ', 3, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 4, '1548', 'DIBUJO I', 4, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 5, '8108', 'SEMINARIO (INTR. A LAS COMPUTADORAS)', 2, 1, 'I AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 6, '8059', 'MATEMÁTICA II', 5, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 7, '8403', 'INGLES II', 3, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 8, '1549', 'AMBIENTE Y SOSTENIBILIDAD', 3, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 9, '8360', 'COMUNICACIÓN ORAL Y ESCRITA', 3, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 10, '1407', 'HISTORIA DE PANAMÁ', 3, 1, 'I AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 11, '1681', 'MODELADO ASISTIDO POR COMPUTADORA', 3, 1, 'I AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 12, '8030', 'SISTEMAS CONTABLES', 3, 1, 'I AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 13, '8084', 'SANEAMIENTO AMBIENTAL', 3, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 14, '7842', 'QUIMICA AMBIENTAL', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 15, '8325', 'MICROBIOLOGIA AMBIENTAL', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 16, '8441', 'ESTÁTICA EN UN PLANO', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 17, '1579', 'TOPOGRAFÍA', 4, 2, 'II AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 18, '1906', 'INTERPRET. DE PLANOS Y ESPECIFIC. OBRAS', 2, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 19, '1907', 'EPIDEMIOLOGÍA AMBIENTAL', 3, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 20, '1908', 'ELEMENTOS DE HIDRÁULICA', 4, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 21, '1578', 'NORMAS TÉCNICAS AMBIENTALES', 2, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 22, '8324', 'DESECHOS SOLIDOS', 3, 2, 'II AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 23, '8139', 'FUENTES Y CAPTACION DE AGUAS', 4, 2, 'II AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 24, '7982', 'PRINCIPIOS DE ECONOMÍA', 3, 2, 'II AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 25, '1909', 'GESTIÓN Y MANEJO DE AGROQUÍMICOS', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 26, '1910', 'MANEJO INTEGRADO DE VECTORES', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 27, '1911', 'SISTEMAS HIDROSANIT: SANITARIO, VENT.', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 28, '8623', 'METODOLOGÍA DE LA INVESTIGACIÓN', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 29, '1912', 'CONTROL DE ALIMENTOS', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 30, '1913', 'ABASTECIMIENTO Y REMOCIÓN DE AGUAS', 3, 3, 'III AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 31, '1914', 'PRESUPUESTOS Y ORGANIZACIÓN DE OBRAS SA.', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 32, '1915', 'SISTEMAS HIDROSANITARIOS: TUBERÍAS A PR.', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 33, '1598', 'EVALUACIÓN DE IMPACTO AMBIENTAL', 3, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 34, '1916', 'TRATAMIENTO DE AGUA Y AGUAS RESIDUALES', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 35, '1917', 'OPERAC. DE PLANTAS DE TRATAMIEN. DE AGUA', 4, 3, 'III AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 36, '1918', 'PRÁCTICA DE LA PROFESIÓN EN SANEAMIENTO', 4, 3, 'III AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 37, '3067', 'ÉTICA PROFESIONAL', 2, 3, 'III AÑO VERANO', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 38, '7554', 'ADMINISTRACIÓN DE EMPRESAS', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 39, '7467', 'ESTADÍSTICA', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 40, '0676', 'MATERIA ELECTIVA', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 41, '0105', 'CAMBIO CLIMÁTICO Y DESARROLLO SOSTENIBLE', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 42, '1919', 'GESTIÓN INTEGRAL DE LA SEGURIDAD OCUPAC.', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 43, '8756', 'TRABAJO DE GRADUACION I', 3, 4, 'IV AÑO PRIMER SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 44, '8743', 'TOPICOS ESPECIALES (TEC. DE ACTUAL. PROF', 2, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 45, '1920', 'EVALUACIÓN DE PROYECTOS DE OBRAS SANITA.', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 46, '7833', 'SALUD PUBLICA Y MEDICINA PREV.', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 47, '1685', 'MANEJO DE CUENCAS', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 48, '0676', 'MATERIA ELECTIVA', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL),
((SELECT id FROM careers WHERE code='TSA'), 49, '8757', 'TRABAJO DE GRADUACION II', 3, 4, 'IV AÑO SEGUNDO SEMESTRE', NULL, NULL);

INSERT IGNORE INTO curriculum_prerequisites (subject_id, prerequisite_subject_id, requirement_type)
SELECT target.id, prerequisite.id, requirement.requirement_type
FROM (
  SELECT 'ISC' career_code, 3 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 4 subject_number, '0030' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 4 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 5 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 6 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 7 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 8 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 9 subject_number, '7710' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 10 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 11 subject_number, '7788' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 12 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 13 subject_number, '7718' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 14 subject_number, '7763' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 15 subject_number, '7988' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 16 subject_number, '8319' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 17 subject_number, '7718' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 17 subject_number, '7763' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 18 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 19 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 20 subject_number, '0709' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 20 subject_number, '7763' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 20 subject_number, '8322' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 21 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 22 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 23 subject_number, '8321' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 23 subject_number, '8320' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 23 subject_number, '8321' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 24 subject_number, '0709' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 25 subject_number, '7156' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 26 subject_number, '7766' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 27 subject_number, '7722' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 28 subject_number, '0032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 30 subject_number, '7179' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 31 subject_number, '7722' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 31 subject_number, '7724' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 32 subject_number, '4868' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 33 subject_number, '4872' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 33 subject_number, '7720' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 34 subject_number, '7727' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 36 subject_number, '7726' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 36 subject_number, '7730' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 37 subject_number, '4425' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 38 subject_number, '7732' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 38 subject_number, '7771' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 39 subject_number, '7724' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 39 subject_number, '8321' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 40 subject_number, '7731' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 41 subject_number, '7732' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 42 subject_number, '7729' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 42 subject_number, '7774' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 43 subject_number, '7729' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 44 subject_number, '7730' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 44 subject_number, '7733' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 45 subject_number, '7153' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 45 subject_number, '7734' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 46 subject_number, '7735' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 46 subject_number, '7736' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 47 subject_number, '7154' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 47 subject_number, '7156' prerequisite_code, 'corequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 48 subject_number, '7734' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 49 subject_number, '7736' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 51 subject_number, '7735' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 52 subject_number, '7739' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 53 subject_number, '7154' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 54 subject_number, '7740' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 55 subject_number, '7156' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 56 subject_number, '7742' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 57 subject_number, '7750' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 58 subject_number, '7750' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 59 subject_number, '7750' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISC' career_code, 61 subject_number, '7742' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 9 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 10 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 11 subject_number, '8319' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 12 subject_number, '8355' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 13 subject_number, '7988' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 16 subject_number, '0741' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 17 subject_number, '0741' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 18 subject_number, '0741' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 19 subject_number, '0709' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 21 subject_number, '0709' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 21 subject_number, '8322' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 22 subject_number, '1564' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 23 subject_number, '1564' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 24 subject_number, '1576' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 25 subject_number, '8528' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 26 subject_number, '1577' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 27 subject_number, '1569' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 28 subject_number, '8353' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 30 subject_number, '1563' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 31 subject_number, '0856' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 32 subject_number, '0849' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 33 subject_number, '1572' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 35 subject_number, '1577' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 36 subject_number, '8528' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 37 subject_number, '0692' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 38 subject_number, '8528' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 39 subject_number, '0687' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 41 subject_number, '8543' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 42 subject_number, '1568' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 44 subject_number, '0689' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 45 subject_number, '8399' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '0696' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '8462' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '0689' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '0754' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '8469' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 49 subject_number, '8623' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 50 subject_number, '8399' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ISW' career_code, 52 subject_number, '0761' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 7 subject_number, '8355' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 9 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 10 subject_number, '7987' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 12 subject_number, '8319' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 17 subject_number, '7988' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 17 subject_number, '8322' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 18 subject_number, '7988' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 18 subject_number, '8322' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 19 subject_number, '0741' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 21 subject_number, '1548' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 23 subject_number, '1580' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 24 subject_number, '8001' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 25 subject_number, '8001' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 27 subject_number, '1579' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 28 subject_number, '1583' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 29 subject_number, '8007' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 30 subject_number, '1583' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 31 subject_number, '1547' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 32 subject_number, '0071' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 33 subject_number, '1579' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 34 subject_number, '1586' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 35 subject_number, '1586' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 36 subject_number, '8013' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 38 subject_number, '7982' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 39 subject_number, '8329' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 41 subject_number, '8020' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 42 subject_number, '1588' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 43 subject_number, '1585' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 44 subject_number, '8020' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 45 subject_number, '8744' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 46 subject_number, '1583' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 48 subject_number, '0075' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 48 subject_number, '1589' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 49 subject_number, '8026' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 50 subject_number, '1592' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 51 subject_number, '8016' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 52 subject_number, '8028' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 54 subject_number, '1182' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 57 subject_number, '8032' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 58 subject_number, '1182' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'ICV' career_code, 59 subject_number, '1549' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 6 subject_number, '8054' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 7 subject_number, '8355' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 11 subject_number, '1548' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 14 subject_number, '8054' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 16 subject_number, '8054' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 18 subject_number, '1681' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 19 subject_number, '8325' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 20 subject_number, '8441' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 21 subject_number, '7842' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 22 subject_number, '7842' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 23 subject_number, '1908' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 25 subject_number, '7842' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 26 subject_number, '1907' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 27 subject_number, '1908' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 29 subject_number, '1907' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 30 subject_number, '1908' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 31 subject_number, '1906' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 32 subject_number, '1911' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 33 subject_number, '1549' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 34 subject_number, '1913' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 35 subject_number, '1913' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 36 subject_number, '1916' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 38 subject_number, '8030' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 39 subject_number, '8059' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 39 subject_number, '8108' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 41 subject_number, '1549' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 42 subject_number, '8084' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 44 subject_number, '7467' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 45 subject_number, '1918' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 46 subject_number, '1907' prerequisite_code, 'prerequisite' requirement_type
  UNION ALL
  SELECT 'TSA' career_code, 47 subject_number, '8139' prerequisite_code, 'prerequisite' requirement_type
) AS requirement
JOIN careers career ON career.code = requirement.career_code
JOIN curriculum_subjects target ON target.career_id = career.id AND target.subject_number = requirement.subject_number
JOIN curriculum_subjects prerequisite ON prerequisite.career_id = career.id AND prerequisite.code = requirement.prerequisite_code;

-- Contraseña común de demo para todas las cuentas: EduCore2026!
-- Tras importar, ejecuta database/rehash_demo_passwords.php para generar un hash bcrypt único por cuenta.
INSERT INTO users (role_id, career_id, full_name, email, password_hash) VALUES
((SELECT id FROM roles WHERE name='system_admin'), NULL, 'María Cedeño', 'maria.cedeno@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='admin'), NULL, 'Víctor Gómez', 'victor.gomez@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='career_coordinator'), (SELECT id FROM careers WHERE code='ISW'), 'Elena Castillo', 'elena.castillo@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='career_coordinator'), (SELECT id FROM careers WHERE code='ISC'), 'Roberto Méndez', 'roberto.mendez@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='career_coordinator'), (SELECT id FROM careers WHERE code='ICV'), 'Camila Morales', 'camila.morales@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='career_coordinator'), (SELECT id FROM careers WHERE code='TSA'), 'Miguel Herrera', 'miguel.herrera@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.');

-- Cada materia tiene una cuenta docente propia, compartida entre sus dos turnos.
INSERT INTO users (role_id, career_id, full_name, email, password_hash)
SELECT teacher_role.id, cs.career_id,
       LEFT(CONCAT('Docente ', career.code, '-', LPAD(cs.subject_number, 3, '0'), ' ', cs.name), 120),
       CONCAT('docente.', LOWER(career.code), '.', LPAD(cs.subject_number, 3, '0'), '@educore.edu'),
       '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'
FROM curriculum_subjects cs
JOIN careers career ON career.id = cs.career_id
JOIN roles teacher_role ON teacher_role.name = 'teacher';

INSERT INTO users (role_id, career_id, full_name, email, password_hash) VALUES
((SELECT id FROM roles WHERE name='student'), (SELECT id FROM careers WHERE code='ISW'), 'Javier Rodríguez', 'javier.rodriguez@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='student'), (SELECT id FROM careers WHERE code='ISW'), 'Sofía Vargas', 'sofia.vargas@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.'),
((SELECT id FROM roles WHERE name='student'), (SELECT id FROM careers WHERE code='ISC'), 'Daniela Pérez', 'daniela.perez@educore.edu', '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.');

INSERT INTO students (user_id, career_id, full_name, email, student_code, year_level) VALUES
((SELECT id FROM users WHERE email='javier.rodriguez@educore.edu'), (SELECT id FROM careers WHERE code='ISW'), 'Javier Rodríguez', 'javier.rodriguez@educore.edu', '2026-ISW-001', 1),
((SELECT id FROM users WHERE email='sofia.vargas@educore.edu'), (SELECT id FROM careers WHERE code='ISW'), 'Sofía Vargas', 'sofia.vargas@educore.edu', '2026-ISW-002', 1),
((SELECT id FROM users WHERE email='daniela.perez@educore.edu'), (SELECT id FROM careers WHERE code='ISC'), 'Daniela Pérez', 'daniela.perez@educore.edu', '2026-ISC-001', 1);

-- Se crean dos ofertas por materia, usando la cuenta docente asociada en ambos turnos.
INSERT INTO courses (career_id, curriculum_subject_id, teacher_id, code, name, shift, credits, capacity)
SELECT cs.career_id, cs.id, teacher.id,
       CONCAT(career.code, '-', LPAD(cs.subject_number, 3, '0'), '-', IF(shift_option.shift = 'diurno', 'D', 'N')),
       LEFT(cs.name, 140), shift_option.shift, GREATEST(cs.credits, 1), 30
FROM curriculum_subjects cs
JOIN careers career ON career.id = cs.career_id
JOIN users teacher
  ON teacher.email = CONCAT('docente.', LOWER(career.code), '.', LPAD(cs.subject_number, 3, '0'), '@educore.edu')
CROSS JOIN (
  SELECT 'diurno' AS shift
  UNION ALL
  SELECT 'nocturno'
) AS shift_option;

INSERT INTO schedules (course_id, weekday, starts_at, ends_at, classroom)
SELECT id, MOD(id - 1, 5) + 1,
       CASE WHEN shift = 'diurno' THEN MAKETIME(8 + MOD(id, 7), 0, 0) ELSE MAKETIME(17 + MOD(id, 5), 0, 0) END,
       CASE WHEN shift = 'diurno' THEN MAKETIME(9 + MOD(id, 7), 0, 0) ELSE MAKETIME(18 + MOD(id, 5), 0, 0) END,
       CONCAT('Aula ', 100 + id)
FROM courses;

-- Cada estudiante de demostración queda matriculado en cuatro cursos de su carrera.
INSERT INTO enrollments (student_id, course_id)
SELECT s.id, c.id
FROM students s
JOIN courses c ON c.career_id = s.career_id AND c.shift = 'diurno'
JOIN curriculum_subjects cs ON cs.id = c.curriculum_subject_id
WHERE s.student_code IN ('2026-ISW-001','2026-ISW-002') AND cs.subject_number BETWEEN 1 AND 4;
INSERT INTO enrollments (student_id, course_id)
SELECT s.id, c.id
FROM students s
JOIN courses c ON c.career_id = s.career_id AND c.shift = 'diurno'
JOIN curriculum_subjects cs ON cs.id = c.curriculum_subject_id
WHERE s.student_code = '2026-ISC-001' AND cs.subject_number BETWEEN 1 AND 4;

INSERT INTO grades (enrollment_id, assessment_name, score, updated_by)
SELECT e.id, 'Parcial 1', 72 + MOD(e.id * 7, 27), c.teacher_id FROM enrollments e JOIN courses c ON c.id=e.course_id;
INSERT INTO grades (enrollment_id, assessment_name, score, updated_by)
SELECT e.id, 'Proyecto', 75 + MOD(e.id * 5, 25), c.teacher_id FROM enrollments e JOIN courses c ON c.id=e.course_id;

INSERT INTO audit_logs (user_id, action, entity, details) VALUES
((SELECT id FROM users WHERE email='maria.cedeno@educore.edu'), 'seed', 'database', 'Esquema y cuentas de demostración cargados.');
