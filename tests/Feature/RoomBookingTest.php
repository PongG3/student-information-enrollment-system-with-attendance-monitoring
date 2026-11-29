<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Program;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\ScheduleChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A room holds one class at a time: the same room at an overlapping time in the same term is refused. */
class RoomBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private Term $term;
    private Term $nextTerm;
    private Program $program;
    private Subject $math;
    private Subject $prog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = $this->makeUser('registrar');
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);
        $this->nextTerm = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2027-01-11', 'end_date' => '2027-05-21']);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->math = Subject::create(['code' => 'MATH101', 'title' => 'College Algebra', 'units' => 3]);
        $this->prog = Subject::create(['code' => 'CS102', 'title' => 'Computer Programming 1', 'units' => 3]);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    /** A class with its own teacher and section, so only the room can clash. */
    private function save(Subject $subject, string $room, array $meeting = [], array $overrides = [], ?ClassOffering $class = null)
    {
        static $section = 0;
        $payload = array_merge([
            'term_id' => $this->term->id, 'subject_id' => $subject->id, 'program_id' => $this->program->id,
            'year_level' => 1, 'section' => chr(65 + ($section++ % 26)), 'teacher_id' => $this->makeUser('teacher')->id,
            'capacity' => 40, 'status' => 'open',
            'meetings' => [array_merge(['day' => 1, 'start' => '08:00', 'end' => '09:30', 'room' => $room], $meeting)],
        ], $overrides);

        $request = $this->actingAs($this->registrar)->from(route('classes.create'));

        return $class
            ? $request->put(route('classes.update', $class), $payload)
            : $request->post(route('classes.store'), $payload);
    }

    public function test_the_same_room_written_differently_is_one_room(): void
    {
        foreach (['Room 101', 'room101', 'ROOM-101', 'Rm. 101', 'Rm 101', 'Room No. 101', 'Room #101', ' 101 '] as $room) {
            $this->assertSame('101', ScheduleChecker::roomKey($room), $room);
        }
        foreach (['Lab 1', 'LAB1', 'lab-1', 'Lab  1'] as $room) {
            $this->assertSame('lab1', ScheduleChecker::roomKey($room), $room);
        }
        $this->assertNotSame(ScheduleChecker::roomKey('Lab 1'), ScheduleChecker::roomKey('Lab 2'));
        $this->assertNotSame(ScheduleChecker::roomKey('Room 101'), ScheduleChecker::roomKey('Room 102'));
        $this->assertSame('', ScheduleChecker::roomKey(null));
        $this->assertSame('', ScheduleChecker::roomKey('  '));
    }

    public function test_a_different_subject_cannot_book_a_room_that_is_taken_at_that_time(): void
    {
        $this->save($this->math, 'Room 101')->assertSessionHasNoErrors();
        $math = ClassOffering::firstOrFail();

        // Same room, overlapping time, written another way: refused, and nothing is saved.
        $this->save($this->prog, '101', ['start' => '09:00', 'end' => '10:30'])
            ->assertRedirect(route('classes.create'))
            ->assertSessionHasErrors(['meetings' => "Room 101 is already booked for {$math->class_code} (MATH101) on Monday 8:00 AM to 9:30 AM (entered as \"Room 101\")."]);
        $this->assertSame(1, ClassOffering::count());

        $this->save($this->prog, 'room-101')->assertSessionHasErrors('meetings');
        $this->assertSame(1, ClassOffering::count());
    }

    public function test_the_room_is_free_at_other_times_days_terms_and_when_the_other_class_is_cancelled(): void
    {
        $this->save($this->math, 'Room 101')->assertSessionHasNoErrors();

        $this->save($this->prog, 'Room 101', ['start' => '09:30', 'end' => '11:00'])->assertSessionHasNoErrors();   // starts as the other ends
        $this->save($this->prog, 'Room 101', ['day' => 2])->assertSessionHasNoErrors();                               // another day
        $this->save($this->prog, 'Room 102')->assertSessionHasNoErrors();                                             // another room
        $this->save($this->prog, '')->assertSessionHasNoErrors();                                                     // no room yet
        $this->save($this->prog, 'Room 101', [], ['term_id' => $this->nextTerm->id])->assertSessionHasNoErrors();      // another term

        ClassOffering::where('subject_id', $this->math->id)->update(['status' => ClassOffering::STATUS_CANCELLED]);
        $this->save($this->prog, 'Room 101', ['start' => '08:00', 'end' => '09:00'])->assertSessionHasNoErrors();      // the booking was cancelled
    }

    public function test_editing_a_class_into_a_taken_room_is_refused_but_keeping_its_own_room_is_fine(): void
    {
        $this->save($this->math, 'Room 101')->assertSessionHasNoErrors();
        $this->save($this->prog, 'Room 202')->assertSessionHasNoErrors();
        $prog = ClassOffering::where('subject_id', $this->prog->id)->firstOrFail();
        $keep = ['program_id' => $prog->program_id, 'section' => $prog->section, 'teacher_id' => $prog->teacher_id];

        $this->save($this->prog, 'Rm 101', [], $keep, $prog)->assertSessionHasErrors('meetings');
        $this->assertSame('Room 202', $prog->meetings()->first()->room);

        $this->save($this->prog, 'Room 202', ['end' => '10:00'], $keep, $prog)->assertSessionHasNoErrors();
        $this->assertSame('10:00', substr($prog->meetings()->first()->end_time, 0, 5));
    }
}
