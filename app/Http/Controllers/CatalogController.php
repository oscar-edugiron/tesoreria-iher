<?php

namespace App\Http\Controllers;

use App\Models\Career;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ->when($catalog === 'grades', fn (Builder $query) => $query->orderBy('sort_order'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('catalogs.index', $this->viewData($catalog) + ['items' => $items]);
    }

    public function create(string $catalog): View
    {
        return view('catalogs.create', $this->viewData($catalog));
    }

    public function store(Request $request, string $catalog): RedirectResponse
    {
        $model = $this->modelFor($catalog);
        $data = $this->validatedData($request, $catalog, null);

        $this->saveRejectingDuplicateName($catalog, fn (): Model => $model::create($data));

        return $this->backToIndex($catalog, 'creado');
    }

    public function edit(string $catalog, int $id): View
    {
        return view('catalogs.edit', $this->viewData($catalog) + ['item' => $this->findItem($catalog, $id)]);
    }

    public function update(Request $request, string $catalog, int $id): RedirectResponse
    {
        $item = $this->findItem($catalog, $id);
        $data = $this->validatedData($request, $catalog, $item);

        $this->saveRejectingDuplicateName($catalog, fn (): bool => $item->update($data));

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

        return $request->validate($rules, $messages);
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
