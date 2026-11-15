<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\StudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Student;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ], [
            'search.string' => 'La búsqueda debe ser texto.',
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
        ]);

        $search = trim(preg_replace('/\s+/u', ' ', $data['search'] ?? '') ?? '');

        $students = Student::query()
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderBy('last_names')
            ->orderBy('first_names')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('students.index', ['students' => $students, 'search' => $search]);
    }

    public function create(): View
    {
        return view('students.create');
    }

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        $student = $this->saveRejectingDuplicateDni(fn (): Student => Student::create($this->studentData($request)));

        return redirect()->route('students.show', $student)->with('status', 'Estudiante registrado correctamente.');
    }

    public function show(Student $student): View
    {
        return view('students.show', ['student' => $student]);
    }

    public function edit(Student $student): View
    {
        return view('students.edit', ['student' => $student]);
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $this->saveRejectingDuplicateDni(fn (): bool => $student->update($this->studentData($request)));

        return redirect()->route('students.show', $student)->with('status', 'Estudiante actualizado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function studentData(StudentRequest $request): array
    {
        return $request->safe()->only(['dni', 'first_names', 'last_names', 'birth_date', 'phone', 'address']);
    }

    /**
     * Si otra petición simultánea guardó el mismo DNI después de validar, la
     * restricción única de la base de datos lo rechaza; se informa como error
     * de validación en vez de un error del servidor.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     */
    private function saveRejectingDuplicateDni(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
        }
    }

    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '\\%_').'%';
        $digits = preg_match('/^[\d\s-]+$/', $search) === 1 ? Student::normalizeDni($search) : '';

        $query->where(function (Builder $query) use ($like, $digits): void {
            $query->where('first_names', 'like', $like)
                ->orWhere('last_names', 'like', $like)
                ->orWhereRaw("concat(first_names, ' ', last_names) like ?", [$like])
                ->orWhereRaw("concat(last_names, ' ', first_names) like ?", [$like]);

            if ($digits !== '') {
                $query->orWhere('dni', 'like', '%'.$digits.'%');
            }
        });
    }
}
