<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\GradeSheet;
use App\Models\Term;
use App\Models\User;

/** Small counts shown on menu items, so people can see what is waiting without opening the dashboard. */
class MenuBadges
{
    /**
     * Counted once per page: the sidebar and the dashboard's "Needs attention" list both use these.
     *
     * @return array<string, int>
     */
    public static function for(User $user): array
    {
        $key = 'menu-badges.' . $user->id;
        $request = request();
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, self::count($user));
        }

        return $request->attributes->get($key);
    }

    /** @return array<string, int> */
    private static function count(User $user): array
    {
        // A teacher: grade sheets the registrar sent back.
        if ($user->role === 'teacher') {
            return [
                'returned_grade_sheets' => GradeSheet::where('status', GradeSheet::RETURNED)
                    ->whereHas('classOffering', fn ($q) => $q->where('teacher_id', $user->id))->count(),
            ];
        }

        if (! in_array($user->role, ['admin', 'registrar'], true)) {
            return [];
        }

        $termId = Term::where('is_current', true)->value('id');

        return [
            'pending_enrollments' => $termId
                ? Enrollment::where('status', Enrollment::STATUS_PENDING)->whereHas('classOffering', fn ($q) => $q->where('term_id', $termId))->count()
                : 0,
            'pending_drop_reports' => \App\Models\DropReport::waiting()->count(),
            'submitted_grade_sheets' => GradeSheet::where('status', GradeSheet::SUBMITTED)->count(),
        ];
    }
}
