<?php

// Friendly names for form fields in error messages ("The term field is required." instead of "The term id field is required.").
// Only these names are set here; every other message comes from Laravel's own English file, which this merges into.
return [
    'attributes' => [
        'term_id' => 'term',
        'from_term_id' => 'term to copy from',
        'academic_year_id' => 'school year',
        'subject_id' => 'subject',
        'program_id' => 'program',
        'program_ids' => 'programs',
        'program_ids.*' => 'program',
        'teacher_id' => 'teacher',
        'student_id' => 'student',
        'enrollment_id' => 'enrollment',
        'class_offering_id' => 'class',
        'class_ids' => 'classes',
        'class_ids.*' => 'class',
        'prerequisite_ids' => 'prerequisites',
        'prerequisite_ids.*' => 'prerequisite',
        'requirement_id' => 'requirement',
        'lec_units' => 'lecture units',
        'lab_units' => 'laboratory units',
        'lec_hours' => 'lecture hours',
        'lab_hours' => 'laboratory hours',
    ],
];
