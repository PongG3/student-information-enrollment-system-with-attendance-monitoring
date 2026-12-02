<?php

namespace App\Http\Controllers;

use App\Models\Fee;
use App\Models\Program;
use App\Models\Term;
use App\Support\AuditLogger;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fee setup, term by term (administrator and registrar): tuition per unit, fixed fees per term and laboratory fees,
 * for every program or for one. Each term keeps its own rates, so changing next term's fees never changes what an
 * earlier term's students were charged. A new term starts by copying the previous term's fees.
 */
class FeeController extends Controller
{
    public function index(Request $request)
    {
        $terms = Term::with('academicYear')->orderByDesc('start_date')->get();
        $term = $terms->firstWhere('id', $request->integer('term')) ?? $terms->firstWhere('is_current', true) ?? $terms->first();

        $fees = $term ? Fee::with('program')->where('term_id', $term->id)->get()
            ->sortBy(fn ($f) => ($f->program?->code ?? '') . '|' . array_search($f->basis, array_keys(Fee::BASES)) . '|' . sprintf('%010d', $f->id))->values() : collect();
        // The latest earlier term that has fees, to copy from.
        $copyFrom = $term && $fees->isEmpty()
            ? Term::with('academicYear')->where('start_date', '<', $term->start_date)->whereHas('fees')->orderByDesc('start_date')->first()
            : null;

        return view('fees.index', [
            'terms' => $terms,
            'term' => $term,
            'fees' => $fees,
            'copyFrom' => $copyFrom,
            'programs' => Program::orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $fee = Fee::create($data);

        AuditLogger::log('fee.created', $fee, "Added fee {$fee->name} ({$this->describe($fee)}) to {$fee->term->name} · {$fee->term->academicYear->name}", null, $data);

        return redirect()->route('fees.index', ['term' => $fee->term_id])->with('success', "{$fee->name} added.");
    }

    public function update(Request $request, Fee $fee)
    {
        $old = $fee->only(['name', 'basis', 'amount', 'program_id']);
        $data = $this->validated($request);
        unset($data['term_id']);   // a fee stays in its term
        $fee->update($data);

        AuditLogger::log('fee.updated', $fee, "Changed fee {$fee->name} ({$this->describe($fee)}) of {$fee->term->name} · {$fee->term->academicYear->name}", $old, $data);

        return redirect()->route('fees.index', ['term' => $fee->term_id])->with('success', "{$fee->name} updated. Balances use the new amount.");
    }

    public function destroy(Fee $fee)
    {
        $fee->delete();
        AuditLogger::log('fee.deleted', null, "Removed fee {$fee->name} ({$this->describe($fee)}) from {$fee->term->name} · {$fee->term->academicYear->name}", $fee->only(['name', 'basis', 'amount', 'program_id']));

        return redirect()->route('fees.index', ['term' => $fee->term_id])->with('success', "{$fee->name} removed.");
    }

    /** The two payment due dates of a term (half of the fees by each). */
    public function dueDates(Request $request, Term $term)
    {
        $data = $request->validate([
            'midterm_payment_due_on' => ['nullable', 'date_format:Y-m-d'],
            'final_payment_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:midterm_payment_due_on'],
        ], ['final_payment_due_on.after_or_equal' => 'The finals due date must be on or after the midterm due date.']);
        $old = ['midterm_payment_due_on' => $term->midterm_payment_due_on?->toDateString(), 'final_payment_due_on' => $term->final_payment_due_on?->toDateString()];
        $term->update($data);

        AuditLogger::log('term.payment_due_dates', $term, "Set the payment due dates of {$term->name} · {$term->academicYear->name}", $old, $data);

        return redirect()->route('fees.index', ['term' => $term->id])->with('success', 'Payment due dates saved.');
    }

    /** Start a term's fees from an earlier term's (only while the term has none). */
    public function copy(Request $request)
    {
        $data = $request->validate([
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'from_term_id' => ['required', 'integer', 'exists:terms,id', 'different:term_id'],
        ]);
        $term = Term::with('academicYear')->findOrFail($data['term_id']);
        if (Fee::where('term_id', $term->id)->exists()) {
            return back()->with('error', "{$term->name} already has fees. Change them one by one instead.");
        }

        $source = Fee::where('term_id', $data['from_term_id'])->get();
        DB::transaction(function () use ($source, $term) {
            foreach ($source as $fee) {
                Fee::create(['term_id' => $term->id] + $fee->only(['program_id', 'name', 'basis', 'amount']));
            }
        });

        AuditLogger::log('fee.copied', $term, "Copied {$source->count()} fees into {$term->name} · {$term->academicYear->name}");

        return redirect()->route('fees.index', ['term' => $term->id])->with('success', "Copied {$source->count()} fees. Change any amount that is different this term.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'name' => ['required', 'string', 'max:100'],
            'basis' => ['required', Rule::in(array_keys(Fee::BASES))],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999.99'],
        ], [], ['program_id' => 'program', 'basis' => 'charged']);
    }

    private function describe(Fee $fee): string
    {
        return Num::peso($fee->amount) . ' ' . Fee::BASES[$fee->basis][1] . ($fee->program ? ', ' . $fee->program->code . ' only' : '');
    }
}
