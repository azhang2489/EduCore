<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de prueba de EduCore basados en los planes de estudio de la UTP
 * (Ing. Civil 2025, Ing. Industrial 2025, Ing. de Sistemas Computacionales 2009).
 *
 * Formato de los planes: "@año semestre" cambia el bloque; luego "codigo|nombre|creditos|prerrequisitos".
 * Semestre 0 = verano previo (pre-universitario). Los veranos se agrupan con el semestre par del año.
 * Todas las cuentas usan la contraseña: password
 */
class UtpSeeder extends Seeder
{
    private string $hash;
    private $now;

    private const CIV = <<<'TXT'
@1 1
8360|COMUNICACIÓN ORAL Y ESCRITA|3|
8355|INGLÉS I|3|
7987|CÁLCULO I|5|
1547|QUÍMICA I|4|
8319|FÍSICA I (MECÁNICA)|5|
1403|GEOGRAFÍA DE PANAMÁ|3|
@1 2
8403|INGLÉS II|3|8355
1548|DIBUJO I|4|
7988|CÁLCULO II|5|7987
8322|CÁLCULO III|4|7987
0741|DESARROLLO LÓGICO Y ALGORITMOS|4|
8320|FÍSICA II (ELECTRICIDAD Y MAGNETISMO)|5|8319
1407|HISTORIA DE PANAMÁ|3|
8030|SISTEMAS CONTABLES|3|
@2 3
1549|AMBIENTE Y SOSTENIBILIDAD|3|
1579|TOPOGRAFÍA|4|
1580|MÉTODOS MATEMÁTICOS PARA INGENIERÍA I|4|7988,8322
8001|ESTÁTICA|4|7988,8322
1680|PROGRAMACIÓN|3|0741
@2 4
0071|MÉTODOS ESTADÍSTICOS EN INGENIERÍA|3|
1681|MODELADO ASISTIDO POR COMPUTADORA|3|1548
7982|PRINCIPIOS DE ECONOMÍA|3|
1582|MÉTODOS MATEMÁTICOS PARA INGENIERÍA II|4|1580
8007|DINÁMICA|4|8001
1583|MECÁNICA DE CUERPOS DEFORMABLES I|4|8001
3067|ÉTICA PROFESIONAL|2|
1584|PRÁCTICA DE CAMPO|3|1579
@3 5
1585|MECÁNICA DE CUERPOS DEFORMABLES II|4|1583
8013|MECÁNICA DE FLUIDOS|4|8007
1586|ESTRUCTURAS I|4|1583
1682|GEOLOGÍA APLICADA A OBRAS CIVILES|3|1547
8623|METODOLOGÍA DE LA INVESTIGACIÓN|3|0071
8329|ELEMENTOS DE GEOMÁTICA|4|1579
@3 6
1588|ESTRUCTURAS II|4|1586
1589|HORMIGÓN I|4|1586
8020|HIDRÁULICA|4|8013
8016|MATERIALES DE CONSTR. Y NORM. DE ENSAYO|4|
8744|EVALUACIÓN DE PROYECTOS DE OBRAS CIVILES|3|7982
1590|INTRODUCCIÓN A LAS HERRAMIENTAS SIG|3|8329
0074|INST. ELÉCTRICAS Y MEC. EN OBRAS CIVILES|3|
8039|MEDICIONES HIDROLÓGICAS Y AMBIENTALES|2|8020
@4 7
0075|MODELACIÓN DE ESTRUCTURAS|3|1588
1591|ESTRUCTURAS METÁLICAS|4|1585
8026|HIDROLOGÍA|3|8020
1592|INGENIERÍA EN TRANSPORTE I|4|8744
8028|MECÁNICA DE SUELOS|4|1583
0676-1|MATERIA ELECTIVA I|3|
@4 8
1593|HORMIGÓN II|4|0075,1589
8032|SUMINISTRO Y RECOLECCIÓN DE AGUAS|4|8026
1594|INGENIERÍA DE TRANSPORTE II|4|1592
1182|MÉTODOS Y COSTOS DE CONSTRUCCIÓN|4|8016
1595|INGENIERÍA GEOTÉCNICA|4|8028
0676-2|MATERIA ELECTIVA II|3|
1596|SEGURIDAD DE LA CONSTRUCCIÓN|3|1182
8051|LEGISLACIÓN DE TRABAJO|3|
8046|TRABAJO DE GRADUACIÓN I|3|
@5 9
1597|TRATAMIENTO DE AGUAS Y AGUAS RESIDUALES|4|8032
1183|PLANEAMIENTO Y CONTROL DE PROYECTOS|4|1182
1598|EVALUACIÓN DE IMPACTO AMBIENTAL|3|1549
0077|CONTROL DE CALIDAD EN OBRAS CIVILES|3|
0676-3|MATERIA ELECTIVA III|3|
0676-4|MATERIA ELECTIVA IV|3|
8053|TRABAJO DE GRADUACIÓN II|3|
TXT;

    private const IND = <<<'TXT'
@1 1
8355|INGLÉS I|3|
1403|GEOGRAFÍA DE PANAMÁ|3|
7987|CÁLCULO I|5|
0741|DESARROLLO LÓGICO Y ALGORITMOS|4|
1547|QUÍMICA I|4|
1548|DIBUJO I|4|
@1 2
7988|CÁLCULO II|5|7987
8322|CÁLCULO III|4|7987
8319|FÍSICA I (MECÁNICA)|5|
8320|FÍSICA II (ELECTRICIDAD Y MAGNETISMO)|5|8319
8360|COMUNICACIÓN ORAL Y ESCRITA|3|
8403|INGLÉS II|3|8355
@2 3
1407|HISTORIA DE PANAMÁ|3|
0709|ECUACIONES DIFERENCIALES ORDINARIAS|5|7988
1688|TECNOLOGÍA MECÁNICA|3|1548
0542|MECÁNICA|4|7988
3020|ADMINISTRACIÓN|3|
8030|SISTEMAS CONTABLES|3|
@2 4
8321|MATEMÁTICAS SUPERIORES PARA ING.|5|0709
8442|MÉTODOS NUMÉRICOS|4|0741,8322
2681|RESISTENCIA DE MATERIALES I|4|0542,0709
3024|SISTEMAS ELÉCTRICOS|4|8320
3023|MICROECONOMÍA|3|3020,7987
3957|CONTABILIDAD DE COSTOS|3|8030
@3 5
8443|ESTADÍSTICA I|4|7988
3055|FORMACIÓN DE EMPRENDEDORES|3|3020,8030
3050|TERMODINÁMICA I|4|8320,8321
3026|MACROECONOMÍA|3|3023
8530|CIENCIA DE LOS MATERIALES I|3|1547
3053|COMPORTAMIENTO ORGANIZACIONAL|3|3020
@3 6
7215|DINÁMICA APLICADA Y TEORÍA DE CONTROL|4|0542,8321
8444|ESTADÍSTICA II|4|8443
3051|DISEÑO MECÁNICO|3|2681
8543|INGENIERÍA ECONÓMICA|4|
3060|SEGURIDAD E HIGIENE OCUPACIONAL|3|
3025|PROCESOS DE FLUJO|4|0542
@4 7
3056|GESTIÓN DE CALIDAD I|3|8444
3057|ESTUDIO DE TRABAJO|5|3060
7223|INVESTIGACIÓN DE OPERACIONES I|4|8321
0241|METODOLOGÍA DE LA INVESTIGACIÓN|4|8444
8542|ADMINISTRACIÓN DE RECURSOS HUMANOS|4|3053
0591|DISEÑO DE EXPERIMENTOS|3|8444
@4 8
1551|MERCADEO|3|8444
7230|INVESTIGACIÓN DE OPERACIONES II|4|7223
3061|GESTIÓN DE CALIDAD II|4|3056
7235|PROCESO DE FABRICACIÓN|4|3057
8536|ADMINISTRACIÓN FINANCIERA|4|8543
0676-1|MATERIA ELECTIVA I|3|
1180|INTRODUCCIÓN A LA VIDA LABORAL|1|
@5 9
3063|LEGISLACIÓN LABORAL Y COMERCIAL|3|
1549|AMBIENTE Y SOSTENIBILIDAD|3|
0548|FORMULACIÓN Y EVALUACIÓN DE PROYECTOS|4|8536
0549|PLANIFICACIÓN I|4|7230
0676-2|MATERIA ELECTIVA II|3|
3067|ÉTICA PROFESIONAL|2|
7651|TRABAJO DE GRADUACIÓN I|3|
@5 10
1552|SIMULACIÓN DE EVENTOS DISCRETOS|3|7230,8444
3070|GERENCIA DE PROYECTOS|4|0548
7234|DISEÑOS DE SIST. DE INFORMACIÓN|3|0741
0551|PLANIFICACIÓN II|4|0549
0676-3|MATERIA ELECTIVA III|3|
7652|TRABAJO DE GRADUACIÓN II|3|
TXT;

    private const SIS = <<<'TXT'
@1 0
0030|PRE-CÁLCULO|3|
0032|COMPETENCIAS ACADÉMICAS Y PROF.|0|
@1 1
7715|FUNDAMENTOS DE INFORMÁTICA|4|0032
7987|CÁLCULO I|5|0030,0032
7788|INGLÉS CIENTÍFICO I|3|0032
7979|DIBUJO LINEAL Y GEOMETRÍA DESCRIPTIVA|4|0032
7710|PROGRAMACIÓN DE COMPUTADORAS I|4|0032
7717|INTRODUCCIÓN A LA ING. DE SIST. COMP.|3|0032
@1 2
7718|ESTRUCT. DE DATOS Y ALGORITMOS I|4|7710
7988|CÁLCULO II|5|7987
7168|INGLÉS CIENTÍFICO II|3|7788
8319|FÍSICA I (MECÁNICA)|5|7987
7763|PROGRAMACIÓN DE COMP. II|4|
@2 3
7766|PROGRAMACIÓN DE COMPUTADORAS III|4|7763
0709|ECUACIONES DIFERENCIALES ORDINARIAS|5|7988
8320|FÍSICA II (ELECTRIC. Y MAGNET.)|5|8319
7156|EST. DE DATOS Y ALGORITMOS II|3|7718,7763
2375|REDACCIÓN DE INFORMES TÉCNICOS|3|0032
8322|CÁLCULO III|4|7987
@2 4
7722|MÉTODOS NUMÉRICOS PARA ING.|4|0709,7763,8322
7720|CONTABILIDAD GENERAL|4|0032
8321|MATEMÁTICAS SUPERIORES PARA ING.|5|0032
7179|CIRCUITOS ELÉCTRICOS|4|8320
7724|MECÁNICA|4|0709
7771|PROGRAMACIÓN DE COMPUTADORAS V|4|7156
@3 5
4868|ANÁLISIS Y DISEÑO DE SISTEMAS I|4|7766
7726|INVESTIGACIÓN DE OPERACIONES I|3|7722
0764|SOCIOLOGÍA|3|0032
7727|ESTADÍSTICA|3|
4425|CIRCUITOS LÓGICOS|4|7179
7728|CIENCIAS TERMOFLUÍDICAS|3|7722,7724
@3 6
4872|ANÁLISIS Y DISEÑO DE SISTEMAS II|4|4868
7729|ADMON. DE CENTROS INFORMÁTICOS|4|7720
7730|PROBABILIDAD|4|7727
7774|ECONOMÍA|3|
7731|INVESTIGACIÓN DE OPERACIONES II|3|7726
7732|ORGANIZ. Y ARQUIT. DE COMPUT. I|3|4425
@4 7
7153|SISTEMAS OPERATIVOS I|3|7732,7771
7733|SISTEMAS DINÁMICOS|4|7724,8321
7103|TEORÍA DE OPTIMIZACIÓN|3|7731
7734|ORG. Y ARQUIT. DE COMPUT. II|3|7732
7735|DECISIONES FINANCIERAS|3|7729,7774
7736|AUDITORÍA DE SIST. AUTOMATIZADOS|3|7729
@4 8
7737|SIMULACIÓN DE SISTEMAS|4|7730,7733
7154|SISTEMAS OPERATIVOS II|3|7153,7734
7738|SISTEMAS DE INFORMACIÓN GERENCIAL|4|7735,7736
7739|BASES DE DATOS I|4|7156
7740|COMUNICACIÓN DE DATOS I|4|7734
7226|ADMON. DE RECURSOS HUMANOS|3|7736
7742|METODOLOGÍA DE INVESTIGACIÓN|3|
@5 9
4361|INGENIERÍA ECONÓMICA I|3|7735
7750|COMPUTACIÓN I|4|7739
7751|DISEÑO DE COMPUTADORAS|4|7154
7752|COMUNICACIÓN DE DATOS II|3|7740
7745|DERECHO|4|7156
7716|TRABAJO DE GRADUACIÓN I|3|7742
@5 10
7754|GRÁFICAS POR COMPUTADORAS|3|7750
7755|COMPUTACIÓN II|4|7750
7756|COMPUTACIÓN III|4|7750
7749|ÉTICA PROFESIONAL|2|
7719|TRABAJO DE GRADUACIÓN II|3|7742
TXT;

    private function plans(): array
    {
        return [
            'LIC-CIV' => ['faculty' => 'FIC', 'name' => 'Licenciatura en Ingeniería Civil', 'plan_year' => 2025, 'courses' => $this->parse(self::CIV)],
            'LIC-IND' => ['faculty' => 'FII', 'name' => 'Licenciatura en Ingeniería Industrial', 'plan_year' => 2025, 'courses' => $this->parse(self::IND)],
            'LIC-SIS' => ['faculty' => 'FISC', 'name' => 'Licenciatura en Ingeniería de Sistemas Computacionales', 'plan_year' => 2009, 'courses' => $this->parse(self::SIS)],
        ];
    }

    private function parse(string $text): array
    {
        $out = [];
        $year = 1;
        $sem = 1;
        foreach (preg_split('/\R/', trim($text)) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($line[0] === '@') {
                [$year, $sem] = array_map('intval', explode(' ', substr($line, 1)));
                continue;
            }
            [$code, $name, $credits, $pre] = array_pad(explode('|', $line), 4, '');
            $out[] = [
                'code' => (string) $code,
                'name' => $name,
                'credits' => (int) $credits,
                'pre' => $pre === '' ? [] : explode(',', $pre),
                'year' => $year,
                'sem' => $sem,
            ];
        }

        return $out;
    }

    public function run(): void
    {
        mt_srand(2027);
        $this->hash = Hash::make('password');
        $this->now = now();

        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $now = $this->now;
        $plans = $this->plans();

        // --- Facultades ---
        $facultyId = [];
        foreach ([
            'FIC' => 'Facultad de Ingeniería Civil',
            'FII' => 'Facultad de Ingeniería Industrial',
            'FISC' => 'Facultad de Ingeniería de Sistemas Computacionales',
        ] as $code => $name) {
            $facultyId[$code] = DB::table('faculties')->insertGetId([
                'code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // --- Asignaturas (únicas por código) y prerrequisitos ---
        $courseData = [];
        $courseFaculty = [];
        $preSets = [];
        foreach ($plans as $plan) {
            $inPlan = array_column($plan['courses'], 'code');
            foreach ($plan['courses'] as $c) {
                $courseData[$c['code']] ??= ['name' => $c['name'], 'credits' => $c['credits']];
                $courseFaculty[$c['code']] ??= $plan['faculty'];
                $preSets[$c['code']][] = array_values(array_intersect($c['pre'], $inPlan));
            }
        }

        $rows = [];
        foreach ($courseData as $code => $d) {
            $rows[] = [
                'code' => (string) $code, 'name' => $d['name'], 'credits' => $d['credits'],
                'weekly_hours' => null, 'description' => null, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('courses')->insert($chunk);
        }
        $courseId = DB::table('courses')->pluck('id', 'code')->all();

        // Los prerrequisitos son globales por asignatura: si una asignatura está en varios
        // planes con prerrequisitos distintos, se conservan solo los comunes a todos.
        $rows = [];
        foreach ($preSets as $code => $sets) {
            $final = count($sets) > 1 ? array_intersect(...$sets) : $sets[0];
            foreach ($final as $p) {
                $rows[] = [
                    'course_id' => $courseId[$code], 'prerequisite_id' => $courseId[$p],
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('course_prerequisites')->insert($chunk);
        }

        // --- Carreras y planes de estudio ---
        $programId = [];
        foreach ($plans as $pcode => $plan) {
            $programId[$pcode] = DB::table('programs')->insertGetId([
                'faculty_id' => $facultyId[$plan['faculty']], 'code' => $pcode, 'name' => $plan['name'],
                'plan_year' => $plan['plan_year'], 'total_credits' => array_sum(array_column($plan['courses'], 'credits')),
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $rows = [];
            foreach ($plan['courses'] as $c) {
                $rows[] = [
                    'program_id' => $programId[$pcode], 'course_id' => $courseId[$c['code']], 'semester' => $c['sem'],
                    'is_required' => ! str_starts_with($c['code'], '0676'), 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::table('program_courses')->insert($rows);
        }

        // --- Períodos ---
        $histTerm = DB::table('terms')->insertGetId([
            'name' => '2026-II', 'starts_on' => '2026-08-03', 'ends_on' => '2026-12-05',
            'enrollment_opens_at' => '2026-07-01 08:00:00', 'enrollment_closes_at' => '2026-08-14 17:00:00',
            'is_current' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $term = DB::table('terms')->insertGetId([
            'name' => '2027-I', 'starts_on' => $now->copy()->addDays(60)->toDateString(),
            'ends_on' => $now->copy()->addDays(180)->toDateString(),
            'enrollment_opens_at' => $now->copy()->subDays(3), 'enrollment_closes_at' => $now->copy()->addDays(30),
            'is_current' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        // --- Administradores y secretarias (solo lectura) ---
        $staff = [];
        for ($i = 1; $i <= 2; $i++) {
            $staff[] = ["Administrador $i", "admin$i@educore.test", 'admin'];
        }
        for ($i = 1; $i <= 3; $i++) {
            $staff[] = ["Secretaría $i", "secretaria$i@educore.test", 'secretary'];
        }
        $this->makeUsers($staff);

        // --- Docentes: 2 por asignatura ---
        $people = [];
        $teacherMeta = [];
        $n = 0;
        foreach (array_keys($courseData) as $code) {
            foreach ([0, 1] as $s) {
                $n++;
                $email = sprintf('docente%03d@educore.test', $n);
                $people[] = [$this->personName($n), $email, 'teacher'];
                $teacherMeta[] = [$code, $s, $email, $n];
            }
        }
        $userIds = $this->makeUsers($people);
        $rows = [];
        foreach ($teacherMeta as [$code, $s, $email, $num]) {
            $rows[] = [
                'user_id' => $userIds[$email], 'faculty_id' => $facultyId[$courseFaculty[$code]],
                'employee_code' => sprintf('DOC-%04d', $num), 'title' => ['Ing.', 'Mgtr.', 'Dr.'][$num % 3],
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('teachers')->insert($chunk);
        }
        $teacherId = DB::table('teachers')->pluck('id', 'employee_code')->all();

        // --- Secciones del período actual (A y B, cada una con su docente) + horarios ---
        $sectionId = [];
        $schedules = [];
        $i = 0;
        foreach ($teacherMeta as [$code, $s, $email, $num]) {
            $letter = $s === 0 ? 'A' : 'B';
            $sid = DB::table('sections')->insertGetId([
                'course_id' => $courseId[$code], 'term_id' => $term,
                'teacher_id' => $teacherId[sprintf('DOC-%04d', $num)], 'code' => $letter,
                'capacity' => 40, 'enrolled_count' => 0, 'classroom' => 'Aula ' . (100 + $i % 40),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $sectionId[$code . '|' . $letter] = $sid;
            $hour = 7 + 2 * (intdiv($i, 2) % 7);
            foreach (($i % 2 === 0 ? [1, 3] : [2, 4]) as $day) {
                $schedules[] = [
                    'section_id' => $sid, 'day_of_week' => $day,
                    'starts_at' => sprintf('%02d:00:00', $hour), 'ends_at' => sprintf('%02d:00:00', $hour + 2),
                    'room' => 'Aula ' . (100 + $i % 40), 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            $i++;
        }
        foreach (array_chunk($schedules, 200) as $chunk) {
            DB::table('section_schedules')->insert($chunk);
        }

        // --- Secciones históricas (período 2026-II) para registrar asignaturas ya aprobadas ---
        $histSection = [];
        foreach ($courseId as $code => $cid) {
            $histSection[$cid] = DB::table('sections')->insertGetId([
                'course_id' => $cid, 'term_id' => $histTerm, 'teacher_id' => null, 'code' => 'H',
                'capacity' => 999, 'enrolled_count' => 0, 'classroom' => null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // --- Estudiantes: 2 por carrera y año, con asignaturas de años anteriores aprobadas ---
        $people = [];
        $studs = [];
        $seq = 0;
        foreach ($plans as $pcode => $plan) {
            foreach (range(1, 5) as $y) {
                foreach ([1, 2] as $k) {
                    $seq++;
                    $email = sprintf('est-%s-%d-%d@educore.test', strtolower(substr($pcode, 4)), $y, $k);
                    $people[] = [$this->personName($seq + 1000), $email, 'student'];
                    $studs[] = [$pcode, $y, $email, $seq];
                }
            }
        }
        $userIds = $this->makeUsers($people);
        $rows = [];
        foreach ($studs as [$pcode, $y, $email, $num]) {
            $rows[] = [
                'user_id' => $userIds[$email], 'program_id' => $programId[$pcode],
                'student_code' => sprintf('%d-%04d', 2027 - $y, $num),
                'national_id' => sprintf('8-%d-%04d', 700 + $num, 1000 + $num),
                'admission_year' => 2027 - $y, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('students')->insert($rows);
        $studentId = DB::table('students')->pluck('id', 'student_code')->all();

        $rows = [];
        foreach ($studs as [$pcode, $y, $email, $num]) {
            $sid = $studentId[sprintf('%d-%04d', 2027 - $y, $num)];
            foreach ($plans[$pcode]['courses'] as $c) {
                if ($c['sem'] === 0 || $c['year'] < $y) {
                    $rows[] = [
                        'student_id' => $sid, 'section_id' => $histSection[$courseId[$c['code']]],
                        'status' => 'passed', 'final_grade' => mt_rand(71, 100),
                        'enrolled_at' => '2026-08-05 09:00:00', 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('enrollments')->insert($chunk);
        }

        // --- Casos de prueba para la matrícula ---
        // 1) Cálculo I sección A con cupo 1.  2) Cálculo I A y Física I A chocan (lun/mié 7-9).
        $a = $sectionId['7987|A'];
        $b = $sectionId['8319|A'];
        DB::table('sections')->where('id', $a)->update(['capacity' => 1]);
        DB::table('section_schedules')->whereIn('section_id', [$a, $b])->delete();
        $rows = [];
        foreach ([$a, $b] as $sid) {
            foreach ([1, 3] as $day) {
                $rows[] = [
                    'section_id' => $sid, 'day_of_week' => $day, 'starts_at' => '07:00:00', 'ends_at' => '09:00:00',
                    'room' => 'Aula 100', 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        DB::table('section_schedules')->insert($rows);
        // 3) Prerrequisito sin aprobar: cualquier estudiante de 1.er año que intente Cálculo II (7988).

        $this->command?->info(sprintf(
            'EduCore: %d asignaturas, %d docentes, %d estudiantes. Contraseña de todas las cuentas: password',
            count($courseData), count($teacherMeta), count($studs)
        ));
    }

    /** @param array<int, array{0:string,1:string,2:string}> $people [nombre, email, rol] */
    private function makeUsers(array $people): array
    {
        $rows = array_map(fn ($p) => [
            'name' => $p[0], 'email' => $p[1], 'role' => $p[2], 'password' => $this->hash,
            'email_verified_at' => $this->now, 'created_at' => $this->now, 'updated_at' => $this->now,
        ], $people);
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('users')->insert($chunk);
        }
        $ids = [];
        foreach (array_chunk(array_column($people, 1), 200) as $emails) {
            $ids += DB::table('users')->whereIn('email', $emails)->pluck('id', 'email')->all();
        }

        return $ids;
    }

    private function personName(int $n): string
    {
        $f = ['Carlos', 'María', 'José', 'Ana', 'Luis', 'Carmen', 'Jorge', 'Rosa', 'Miguel', 'Elena', 'Pedro', 'Laura', 'Ricardo', 'Diana', 'Fernando',
            'Gabriela', 'Javier', 'Patricia', 'Andrés', 'Sofía', 'Manuel', 'Lucía', 'Roberto', 'Marta', 'Daniel', 'Isabel', 'Héctor', 'Verónica', 'Alberto', 'Natalia'];
        $l = ['González', 'Rodríguez', 'Pérez', 'Martínez', 'Sánchez', 'Gómez', 'Díaz', 'Castillo', 'Rivera', 'Morales', 'Ortega', 'Herrera', 'Mendoza', 'Vargas', 'Castro',
            'Ríos', 'Jiménez', 'Navarro', 'Aguilar', 'Cedeño', 'Batista', 'Quintero', 'Arosemena', 'De León', 'Samaniego', 'Pinzón', 'Villarreal', 'Barría', 'Camargo', 'Espinosa'];

        return $f[$n % 30] . ' ' . $l[intdiv($n, 30) % 30] . ' ' . $l[($n * 7 + 3) % 30];
    }
}
