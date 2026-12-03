<?php
declare(strict_types=1);

function student_enrollment_period_groups(array $subjects, string $careerCode): array
{
    $groups = [];
    foreach ($subjects as $subject) {
        $key = (int) $subject['year_level'] . '|' . (string) $subject['period_label'];
        $groups[$key][] = $subject;
    }

    $groups = array_values($groups);
    foreach ($groups as &$group) {
        usort($group, static fn($left, $right) => (int) $left['subject_number'] <=> (int) $right['subject_number']);
    }
    unset($group);
    usort($groups, static fn($left, $right) => ((int) $left[0]['year_level'] <=> (int) $right[0]['year_level'])
        ?: ((int) $left[0]['subject_number'] <=> (int) $right[0]['subject_number']));

    $periodGroups = [];
    $isEngineeringCareer = in_array($careerCode, ['ISC', 'ISW', 'ICV'], true);
    foreach ($groups as $group) {
        $periodLabel = (string) $group[0]['period_label'];
        $isUnspecifiedSemester = stripos($periodLabel, 'SEMESTRE') === false && stripos($periodLabel, 'VERANO') === false;
        $chunks = $isEngineeringCareer && count($group) > 6
            ? array_chunk($group, 6)
            : [$group];

        foreach ($chunks as $index => $chunk) {
            $part = $index + 1;
            $displayLabel = $periodLabel;
            if (count($chunks) > 1) {
                $displayLabel .= $isUnspecifiedSemester ? ' · Semestre ' . $part : ' · Bloque ' . $part;
            }
            $periodGroups[] = [
                'year_level' => (int) $chunk[0]['year_level'],
                'period_label' => $periodLabel,
                'part' => $part,
                'display_label' => $displayLabel,
                'subjects' => $chunk,
            ];
        }
    }

    return $periodGroups;
}

function current_student_enrollment_period(array $periodGroups, int $yearLevel, array $completedSubjectSet): ?array
{
    foreach ($periodGroups as $periodGroup) {
        if ((int) $periodGroup['year_level'] !== $yearLevel) {
            continue;
        }

        foreach ($periodGroup['subjects'] as $subject) {
            if (!isset($completedSubjectSet[(int) $subject['id']])) {
                return $periodGroup;
            }
        }
    }

    return null;
}
