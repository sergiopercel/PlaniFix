<?php

namespace App\Http\Controllers;

use App\Enums\TipoTrabajo;
use App\Models\Categoria;
use App\Models\Ejercicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Catálogo de ejercicios: todos lo consultan; crear, editar y borrar es solo del administrador (ver rutas).
 */
class EjercicioController extends Controller
{
    private const POR_PAGINA = 50;

    /**
     * Listado con búsqueda por nombre y filtro por categoría y/o tipo de trabajo.
     * Por defecto solo los activos; con estado=desactivados, solo los desactivados (para poder reactivarlos).
     * Si la petición viene de la búsqueda en directo (fetch), se devuelve solo la tabla de resultados.
     */
    public function index(Request $request): View|Response
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'exists:categorias,id'],
            'tipo' => ['nullable', Rule::enum(TipoTrabajo::class)],
            'estado' => ['nullable', Rule::in(['desactivados'])],
        ]);

        $categoria = $filtros['categoria'] ?? null;
        $tipo = $filtros['tipo'] ?? null;

        $ejercicios = Ejercicio::query()
            ->where('activo', ($filtros['estado'] ?? null) !== 'desactivados')
            // usos_exists: si se usa en alguna planificación (entonces no se ofrece eliminarlo)
            ->withExists('usos')
            // En MySQL/MariaDB un ENUM se ordena por su posición en la definición (región, movimiento, otros).
            ->with(['categorias' => fn ($query) => $query->orderBy('grupo')->orderBy('orden')])
            ->when($filtros['buscar'] ?? null, fn ($query, $texto) => $query->where('nombre', 'like', "%{$texto}%"))
            // Categoría y tipo se comprueban en la MISMA fila de la tabla intermedia (p. ej. Hombros con tipo Movilidad).
            ->when($categoria || $tipo, fn ($query) => $query->whereHas('categorias', function ($query) use ($categoria, $tipo) {
                $query->when($categoria, fn ($q) => $q->where('categorias.id', $categoria))
                    ->when($tipo, fn ($q) => $q->where('categoria_ejercicio.tipo', $tipo));
            }))
            ->orderBy('nombre')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        if ($request->ajax()) {
            // Misma URL que la página completa: "Vary" evita que el navegador confunda una respuesta con la otra en su caché.
            return response()
                ->view('ejercicios._resultados', ['ejercicios' => $ejercicios, 'filtros' => $filtros])
                ->header('Vary', 'X-Requested-With');
        }

        return view('ejercicios.index', [
            'ejercicios' => $ejercicios,
            'categorias' => Categoria::agrupadas(),
            'tipos' => TipoTrabajo::cases(),
            'filtros' => $filtros,
        ]);
    }

    public function create(): View
    {
        return view('ejercicios.create', $this->datosFormulario());
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        DB::transaction(function () use ($datos) {
            $ejercicio = Ejercicio::create(['nombre' => $datos['nombre'], 'descripcion' => $datos['descripcion'] ?? null]);
            $ejercicio->categorias()->sync($this->clasificacion($datos));
        });

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio creado correctamente.');
    }

    public function edit(Ejercicio $ejercicio): View
    {
        $ejercicio->load('categorias');

        return view('ejercicios.edit', ['ejercicio' => $ejercicio, ...$this->datosFormulario()]);
    }

    public function update(Request $request, Ejercicio $ejercicio): RedirectResponse
    {
        $datos = $this->validar($request, $ejercicio);

        DB::transaction(function () use ($ejercicio, $datos) {
            $ejercicio->update(['nombre' => $datos['nombre'], 'descripcion' => $datos['descripcion'] ?? null]);
            // sync() deja la tabla intermedia exactamente como está marcada en el formulario:
            // añade las nuevas, quita las desmarcadas y actualiza el tipo de las que cambian.
            $ejercicio->categorias()->sync($this->clasificacion($datos));
        });

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio actualizado correctamente.');
    }

    /**
     * Solo se puede borrar un ejercicio que no se ha usado nunca (p. ej. uno creado por error).
     * Si está en alguna planificación, la base de datos lo impediría igualmente (restrictOnDelete):
     * se comprueba antes para dar un aviso claro en lugar de un error.
     */
    public function destroy(Ejercicio $ejercicio): RedirectResponse
    {
        if ($ejercicio->usos()->exists()) {
            return back()->with('error', "«{$ejercicio->nombre}» se usa en alguna planificación y no se puede eliminar. Puedes desactivarlo.");
        }

        // Sus clasificaciones se borran solas (cascadeOnDelete en categoria_ejercicio).
        $ejercicio->delete();

        return back()->with('success', 'Ejercicio eliminado correctamente.');
    }

    /**
     * Deja de aparecer en el buscador del editor. Las planificaciones que ya lo tienen no cambian.
     */
    public function desactivar(Ejercicio $ejercicio): RedirectResponse
    {
        $ejercicio->update(['activo' => false]);

        return back()->with('success', "«{$ejercicio->nombre}» desactivado: ya no aparece al buscar en el editor.");
    }

    public function reactivar(Ejercicio $ejercicio): RedirectResponse
    {
        $ejercicio->update(['activo' => true]);

        return back()->with('success', "«{$ejercicio->nombre}» reactivado: vuelve a aparecer al buscar en el editor.");
    }

    private function datosFormulario(): array
    {
        return ['categorias' => Categoria::agrupadas(), 'tipos' => TipoTrabajo::cases()];
    }

    /**
     * El formulario envía categorias[ID][activa] (casilla) y categorias[ID][tipo] (desplegable).
     */
    private function validar(Request $request, ?Ejercicio $ejercicio = null): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('ejercicios')->ignore($ejercicio)],
            'descripcion' => ['nullable', 'string'],
            'categorias' => ['nullable', 'array'],
            'categorias.*.activa' => ['nullable', 'boolean'],
            'categorias.*.tipo' => ['nullable', 'required_if_accepted:categorias.*.activa', Rule::enum(TipoTrabajo::class)],
        ], [
            'nombre.unique' => 'Ya existe un ejercicio con ese nombre en el catálogo.',
            'categorias.*.tipo.required_if_accepted' => 'Elige el tipo de trabajo de cada categoría marcada.',
        ]);
    }

    /**
     * Convierte lo marcado en el formulario al formato de sync(): [id_categoria => ['tipo' => ...]].
     * Se descartan IDs que no sean categorías reales (formulario manipulado).
     */
    private function clasificacion(array $datos): array
    {
        $marcadas = collect($datos['categorias'] ?? [])->filter(fn (array $categoria) => ! empty($categoria['activa']));
        $existentes = Categoria::whereIn('id', $marcadas->keys())->pluck('id')->all();

        return $marcadas->only($existentes)
            ->map(fn (array $categoria) => ['tipo' => $categoria['tipo']])
            ->all();
    }
}
