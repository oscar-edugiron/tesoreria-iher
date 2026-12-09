<?php

namespace App\Http\Controllers;

use App\Models\Career;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administración de los catálogos que solo tienen nombre: grados, carreras,
 * jornadas y secciones. Los años académicos tienen su propio controlador.
 */
class CatalogController extends Controller
{
    /**
     * Claves de ruta permitidas para el parámetro {catalog}.
     *
     * @var list<string>
     */
    public const KEYS = ['grades', 'careers', 'shifts', 'sections'];

    private const CAREER_GRADES_MESSAGE = 'Una carrera solo puede ofrecerse en grados que exigen carrera.';

    private const GRADE_HAS_CAREERS_MESSAGE = 'Hay carreras que se ofrecen en este grado. Quítelas de esas carreras antes de dejar de exigir carrera.';

    /**
     * Modelo y textos en español de cada catálogo. `feminine` define el género
     * de los mensajes («creado» / «creada»).
     *
     * @var array<string, array{model: class-string<Model>, plural: string, singular: string, singularLower: string, feminine: bool}>
     */
    private const CATALOGS = [
        'grades' => ['model' => Grade::class, 'plural' => 'Grados', 'singular' => 'Grado', 'singularLower' => 'grado', 'feminine' => false],
        'careers' => ['model' => Career::class, 'plural' => 'Carreras', 'singular' => 'Carrera', 'singularLower' => 'carrera', 'feminine' => true],
        'shifts' => ['model' => Shift::class, 'plural' => 'Jornadas', 'singular' => 'Jornada', 'singularLower' => 'jornada', 'feminine' => true],
        'sections' => ['model' => Section::class, 'plural' => 'Secciones', 'singular' => 'Sección', 'singularLower' => 'sección', 'feminine' => true],
    ];

    public function home(): View
    {
        return view('catalogs.home');
    }

    public function index(string $catalog): View
    {
        $model = $this->modelFor($catalog);

        $items = $model::query()
            ->when($catalog === 'grades', fn (Builder $query) => $query->with('nextGrade')->orderBy('sort_order'))
            ->when($catalog === 'careers', fn (Builder $query) => $query->with(['grades' => fn ($grades) => $grades->orderBy('sort_order')->orderBy('name'), 'finalGrade']))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('catalogs.index', $this->viewData($catalog) + ['items' => $items]);
    }

    public function create(string $catalog): View
    {
        return view('catalogs.create', $this->viewData($catalog) + ['nextGradeOptions' => $this->nextGradeOptions($catalog, null), 'careerGradeOptions' => $this->careerGradeOptions($catalog, null)]);
    }

    public function store(Request $request, string $catalog): RedirectResponse
    {
        $model = $this->modelFor($catalog);
        $data = $this->validatedData($request, $catalog, null);

        $this->saveRejectingDuplicateName($catalog, fn (): Model => $this->saveWithCareerGrades($catalog, null, $data));

        return $this->backToIndex($catalog, 'creado');
    }

    public function edit(string $catalog, int $id): View
    {
        $item = $this->findItem($catalog, $id);

        return view('catalogs.edit', $this->viewData($catalog) + ['item' => $item, 'nextGradeOptions' => $this->nextGradeOptions($catalog, $item), 'careerGradeOptions' => $this->careerGradeOptions($catalog, $item)]);
    }

    public function update(Request $request, string $catalog, int $id): RedirectResponse
    {
        $item = $this->findItem($catalog, $id);
        $data = $this->validatedData($request, $catalog, $item);

        $this->saveRejectingDuplicateName($catalog, fn (): Model => $this->saveWithCareerGrades($catalog, $item, $data));

        return $this->backToIndex($catalog, 'actualizado');
    }

    public function deactivate(string $catalog, int $id): RedirectResponse
    {
        $this->findItem($catalog, $id)->update(['is_active' => false]);

        return $this->backToIndex($catalog, 'desactivado');
    }

    public function activate(string $catalog, int $id): RedirectResponse
    {
        $this->findItem($catalog, $id)->update(['is_active' => true]);

        return $this->backToIndex($catalog, 'reactivado');
    }

    /**
     * @return class-string<Model>
     */
    private function modelFor(string $catalog): string
    {
        return self::CATALOGS[$catalog]['model'];
    }

    private function findItem(string $catalog, int $id): Model
    {
        return $this->modelFor($catalog)::query()->findOrFail($id);
    }

    /**
     * Grados que se pueden elegir como «grado siguiente»: los demás grados
     * activos y, al editar, el que ya está asignado aunque esté inactivo.
     *
     * @return Collection<int, Grade>
     */
    private function nextGradeOptions(string $catalog, ?Model $current): Collection
    {
        if ($catalog !== 'grades') {
            return new Collection;
        }

        return Grade::query()
            ->where(function (Builder $query) use ($current): void {
                $query->where('is_active', true);

                if ($current instanceof Grade && $current->next_grade_id !== null) {
                    $query->orWhere('id', $current->next_grade_id);
                }
            })
            ->when($current !== null, fn (Builder $query) => $query->whereKeyNot($current->getKey()))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Grados que se ofrecen como casillas «Se ofrece en» de una carrera: los
     * activos y, al editar, los ya asignados aunque estén inactivos.
     *
     * @return Collection<int, Grade>
     */
    private function careerGradeOptions(string $catalog, ?Model $current): Collection
    {
        if ($catalog !== 'careers') {
            return new Collection;
        }

        return Grade::query()
            ->where(function (Builder $query) use ($current): void {
                $query->where('is_active', true);

                if ($current instanceof Career) {
                    $query->orWhereIn('id', $current->grades()->select('grades.id'));
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Crea o actualiza el elemento. En carreras, bloquea los grados elegidos
     * (`FOR UPDATE`), vuelve a comprobar que exigen carrera y guarda y
     * sincroniza todo en una transacción, de modo que un grado no deje de
     * exigir carrera entre la validación y el guardado. `grade_ids` no es
     * columna. Un nombre repetido por una petición simultánea lo rechaza la
     * restricción única y sale de la transacción como error de validación
     * (ver `saveRejectingDuplicateName()`).
     *
     * @param  array<string, mixed>  $data
     */
    private function saveWithCareerGrades(string $catalog, ?Model $item, array $data): Model
    {
        $gradeIds = array_map('intval', $data['grade_ids'] ?? []);
        unset($data['grade_ids']);

        if ($catalog !== 'careers') {
            if ($item === null) {
                return $this->modelFor($catalog)::create($data);
            }

            if ($item instanceof Grade && ! ($data['requires_career'] ?? true)) {
                return $this->saveInTransaction($catalog, function () use ($item, $data): Model {
                    $locked = Grade::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

                    if ($locked->careers()->exists()) {
                        throw ValidationException::withMessages(['requires_career' => self::GRADE_HAS_CAREERS_MESSAGE]);
                    }

                    $item->update($data);

                    return $item;
                });
            }

            $item->update($data);

            return $item;
        }

        return $this->saveInTransaction($catalog, function () use ($item, $data, $gradeIds): Model {
            if ($gradeIds !== []) {
                $locked = Grade::query()->whereIn('id', $gradeIds)->orderBy('id')->lockForUpdate()->get();

                if ($locked->count() !== count($gradeIds) || $locked->contains(fn (Grade $grade): bool => ! $grade->requires_career)) {
                    throw ValidationException::withMessages(['grade_ids' => self::CAREER_GRADES_MESSAGE]);
                }
            }

            if ($item === null) {
                $item = Career::create($data);
            } else {
                $item->update($data);
            }

            $item->grades()->sync($gradeIds);

            return $item;
        });
    }

    /**
     * Ejecuta el guardado en una transacción. Si la restricción única rechaza
     * el nombre, no se había escrito nada más: se confirma la transacción vacía
     * y se informa como error de validación (igual que fuera de transacción).
     *
     * @param  Closure(): Model  $save
     *
     * @throws ValidationException
     */
    private function saveInTransaction(string $catalog, Closure $save): Model
    {
        $saved = DB::transaction(function () use ($save): ?Model {
            try {
                return $save();
            } catch (UniqueConstraintViolationException) {
                return null;
            }
        });

        if ($saved === null) {
            throw ValidationException::withMessages(['name' => $this->duplicateMessage($catalog)]);
        }

        return $saved;
    }

    /**
     * @return array{catalog: string, texts: array{plural: string, singular: string, singularLower: string, feminine: bool}, hasSortOrder: bool}
     */
    private function viewData(string $catalog): array
    {
        $texts = self::CATALOGS[$catalog];
        unset($texts['model']);

        return ['catalog' => $catalog, 'texts' => $texts, 'hasSortOrder' => $catalog === 'grades'];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, string $catalog, ?Model $current): array
    {
        $name = $request->input('name');

        if (is_string($name)) {
            $request->merge(['name' => trim(preg_replace('/\s+/u', ' ', $name) ?? $name)]);
        }

        $table = (new ($this->modelFor($catalog)))->getTable();

        $rules = ['name' => ['required', 'string', 'max:100', Rule::unique($table, 'name')->ignore($current)]];
        $messages = [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'name.unique' => $this->duplicateMessage($catalog),
        ];

        if ($catalog === 'grades') {
            $rules['sort_order'] = ['required', 'integer', 'between:0,999'];
            $messages += [
                'sort_order.required' => 'El orden es obligatorio.',
                'sort_order.integer' => 'El orden debe ser un número entero.',
                'sort_order.between' => 'El orden debe estar entre 0 y 999.',
            ];
        }

        if ($catalog === 'grades') {
            $request->merge(['is_final' => $request->has('is_final') ? $request->input('is_final') : false]);

            $rules['next_grade_id'] = ['nullable', 'integer', 'exists:grades,id'];

            if ($current !== null) {
                $rules['next_grade_id'][] = Rule::notIn([$current->getKey()]);
            }

            $rules['is_final'] = ['boolean'];
            $messages += [
                'next_grade_id.integer' => 'El grado siguiente no es válido.',
                'next_grade_id.exists' => 'El grado siguiente no existe.',
                'next_grade_id.not_in' => 'Un grado no puede ser su propio grado siguiente.',
                'is_final.boolean' => 'El valor de «Es el último grado» no es válido.',
            ];
        }

        if ($catalog === 'careers') {
            $rules['grade_ids'] = ['nullable', 'array'];
            $rules['grade_ids.*'] = ['integer', 'distinct', Rule::exists('grades', 'id')->where(function ($query) use ($current): void {
                $query->where(function ($query) use ($current): void {
                    $query->where('is_active', true);

                    if ($current instanceof Career) {
                        $query->orWhereIn('id', $current->grades()->select('grades.id'));
                    }
                });
            })];
            $rules['final_grade_id'] = ['nullable', 'integer'];
            $messages += [
                'grade_ids.array' => 'Los grados en que se ofrece la carrera no son válidos.',
                'grade_ids.*.integer' => 'Seleccione grados válidos para la carrera.',
                'grade_ids.*.distinct' => 'Seleccione grados válidos para la carrera.',
                'grade_ids.*.exists' => 'Seleccione grados válidos para la carrera.',
                'final_grade_id.integer' => 'El grado en que egresa no es válido.',
            ];
        }

        if ($catalog === 'grades') {
            $request->merge(['requires_career' => $request->has('requires_career') ? $request->input('requires_career') : false]);
            $rules['requires_career'] = ['boolean'];
            $messages['requires_career.boolean'] = 'El valor de «Exige carrera» no es válido.';
        }

        $data = $request->validate($rules, $messages);

        if ($catalog === 'careers') {
            $this->validateCareerGrades($data);
            $data['final_grade_id'] = $data['final_grade_id'] ?? null;
        }

        if ($catalog === 'grades' && ! $data['requires_career'] && $current instanceof Grade && $current->careers()->exists()) {
            throw ValidationException::withMessages(['requires_career' => self::GRADE_HAS_CAREERS_MESSAGE]);
        }

        if ($catalog === 'grades' && $data['is_final'] && ($data['next_grade_id'] ?? null) !== null) {
            throw ValidationException::withMessages(['is_final' => 'Un grado no puede tener grado siguiente y ser el último grado a la vez.']);
        }

        return $data;
    }

    /**
     * Una carrera solo se ofrece en grados que exigen carrera y egresa en uno
     * de los grados en que se ofrece.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function validateCareerGrades(array $data): void
    {
        $gradeIds = array_map('intval', $data['grade_ids'] ?? []);

        if ($gradeIds !== [] && Grade::query()->whereIn('id', $gradeIds)->where('requires_career', false)->exists()) {
            throw ValidationException::withMessages(['grade_ids' => self::CAREER_GRADES_MESSAGE]);
        }

        $finalGradeId = $data['final_grade_id'] ?? null;

        if ($finalGradeId !== null && ! in_array((int) $finalGradeId, $gradeIds, true)) {
            throw ValidationException::withMessages(['final_grade_id' => 'El grado en que egresa debe ser uno de los grados en que se ofrece la carrera.']);
        }
    }

    private function duplicateMessage(string $catalog): string
    {
        $texts = self::CATALOGS[$catalog];

        return 'Ya existe '.($texts['feminine'] ? 'una' : 'un').' '.$texts['singularLower'].' con este nombre.';
    }

    /**
     * Si otra petición simultánea guardó el mismo nombre después de validar, la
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
    private function saveRejectingDuplicateName(string $catalog, Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => $this->duplicateMessage($catalog)]);
        }
    }

    /**
     * @param  string  $masculineAction  Participio en masculino: creado, actualizado, desactivado, reactivado.
     */
    private function backToIndex(string $catalog, string $masculineAction): RedirectResponse
    {
        $texts = self::CATALOGS[$catalog];
        $action = $texts['feminine'] ? substr($masculineAction, 0, -1).'a' : $masculineAction;

        return redirect()->route('catalogs.index', $catalog)->with('status', $texts['singular'].' '.$action.' correctamente.');
    }
}
