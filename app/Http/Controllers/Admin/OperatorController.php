<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperatorController extends Controller
{
    public function index(): View
    {
        $operators = Operator::query()->withCount('trips')
            ->orderBy('name')->orderBy('id')->paginate(25);

        return view('admin.operators.index', ['operators' => $operators]);
    }

    public function create(): View
    {
        return view('admin.operators.form', ['operator' => new Operator]);
    }

    public function store(Request $request): RedirectResponse
    {
        $operator = Operator::query()->create($this->validateOperator($request));

        return redirect()->route('admin.operators.edit', $operator)->with('status', 'De vervoerder is toegevoegd.');
    }

    public function edit(Operator $operator): View
    {
        $operator->loadCount('trips');

        return view('admin.operators.form', ['operator' => $operator]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $operator->update($this->validateOperator($request));

        return redirect()->route('admin.operators.edit', $operator)->with('status', 'De vervoerder is opgeslagen.');
    }

    public function destroy(Operator $operator): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($operator): bool {
            $lockedOperator = Operator::query()->lockForUpdate()->findOrFail($operator->id);

            if ($lockedOperator->trips()->exists()) {
                return false;
            }

            return $lockedOperator->delete();
        });

        if (! $deleted) {
            return redirect()->route('admin.operators.edit', $operator)->withErrors([
                'operator' => 'Deze vervoerder heeft nog gekoppelde ritten en kan niet worden verwijderd.',
            ]);
        }

        return redirect()->route('admin.operators.index')->with('status', 'De vervoerder is verwijderd.');
    }

    /** @return array{name: string} */
    private function validateOperator(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255']], [
            'name.required' => 'Vul een naam voor de vervoerder in.',
            'name.string' => 'De naam van de vervoerder moet tekst zijn.',
            'name.max' => 'Gebruik maximaal 255 tekens voor de naam van de vervoerder.',
        ]);
    }
}
