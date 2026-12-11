{{-- Dashboard for the registrar and teachers, laid out like the administrator's (dashboard/admin.blade.php):
     the welcome banner, four cards, then what needs attention beside today's attendance. Fits one screen.
     Charts live in Reports; frequent absences are on the Attendance page and in "Needs attention". --}}
<x-app-layout tab-title="Dashboard">
    @include('dashboard._header')

    @include('dashboard._cards', ['compact' => true])

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            @include('dashboard._attention-list')
        </div>
        <div class="col-12 col-lg-6">
            @include('dashboard._today')
        </div>
    </div>
</x-app-layout>
