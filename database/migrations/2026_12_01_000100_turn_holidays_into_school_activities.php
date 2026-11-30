<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Holidays become the Calendar of Activities: planned school activities (holidays, events, exam weeks...), each
 * over one or more days, with "No classes" for those that stop classes. Every existing holiday is kept as a
 * one-day activity with no classes.
 *
 * Sudden suspensions are no longer entered here: the teacher marks "No class" on that day's attendance sheet
 * (attendance_sessions.no_class_reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_activities', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('type', 20)->default('event');   // holiday, event, exam, other (see SchoolActivity::TYPES)
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('no_classes')->default(false);
            $table->timestamps();
            $table->index(['start_date', 'end_date']);
        });

        if (Schema::hasTable('non_class_days')) {
            foreach (DB::table('non_class_days')->orderBy('date')->get() as $day) {
                DB::table('school_activities')->insert([
                    'title' => $day->description,
                    'type' => 'holiday',
                    'start_date' => $day->date,
                    'end_date' => $day->date,
                    'no_classes' => true,
                    'created_at' => $day->created_at,
                    'updated_at' => $day->updated_at,
                ]);
            }
            Schema::drop('non_class_days');
        }

        Schema::table('attendance_sessions', function (Blueprint $table) {
            // Set when the teacher marked the meeting "No class" (sudden suspension, teacher absent...). Such a
            // sheet has no student records: it only says the class did not meet, so it is not a missed sheet.
            $table->string('no_class_reason', 150)->nullable()->after('taken_by');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropColumn('no_class_reason');
        });

        Schema::create('non_class_days', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('description', 150);
            $table->timestamps();
        });
        foreach (DB::table('school_activities')->where('no_classes', true)->orderBy('start_date')->get() as $activity) {
            for ($day = \Carbon\Carbon::parse($activity->start_date); $day->lte(\Carbon\Carbon::parse($activity->end_date)); $day->addDay()) {
                DB::table('non_class_days')->insertOrIgnore([
                    'date' => $day->toDateString(), 'description' => $activity->title,
                    'created_at' => $activity->created_at, 'updated_at' => $activity->updated_at,
                ]);
            }
        }
        Schema::drop('school_activities');
    }
};
