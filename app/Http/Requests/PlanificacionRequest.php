<?php

namespace App\Http\Requests;

use App\Enums\ParteSesion;
use App\Enums\TipoHueco;
use App\Models\Planificacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Datos del editor de planificaciones. Los huecos llegan en un campo JSON con esta forma
 * (la posición de cada hueco es su orden en la lista):
 *
 *   {"activacion": [ {"tipo": "ejercicios", "ejercicios": [{"ejercicio_id": 7, "detalle": "1x12", "negrita": false}]} ],
 *    "principal":  [ {"tipo": "texto", "texto": "Circuito", "negrita": true}, {"tipo": "blanco"} ]}
 */
class PlanificacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Cualquier usuario con sesión puede planificar (las rutas ya exigen el middleware auth).
        return true;
    }

    /**
     * El JSON se convierte en array antes de validar. Si no es un JSON válido queda como null y falla "required".
     */
    protected function prepareForValidation(): void
    {
        $huecos = $this->input('huecos');

        if (is_string($huecos)) {
            $this->merge(['huecos' => json_decode($huecos, true)]);
        }
    }

    public function rules(): array
    {
        $lineas = Planificacion::LINEAS_POR_SESION;

        return [
            'semana_inicio' => ['required', 'integer', 'min:1', 'max:'.Planificacion::ULTIMA_SEMANA],
            'num_semanas' => ['required', 'integer', 'min:1', 'max:'.Planificacion::ULTIMA_SEMANA],
            'sesiones_por_semana' => ['required', 'integer', 'min:1', 'max:'.Planificacion::MAX_SESIONES_SEMANA],

            'huecos' => ['required', 'array:activacion,principal'],
            'huecos.activacion' => ['array', 'list', "max:{$lineas}"],
            'huecos.principal' => ['array', 'list', "max:{$lineas}"],

            'huecos.*.*.tipo' => ['required', Rule::enum(TipoHueco::class)],
            'huecos.*.*.texto' => ['required_if:huecos.*.*.tipo,texto', 'nullable', 'string', 'max:500'],
            'huecos.*.*.negrita' => ['boolean'],

            'huecos.*.*.ejercicios' => ['required_if:huecos.*.*.tipo,ejercicios', 'array', 'list'],
            'huecos.*.*.ejercicios.*.ejercicio_id' => ['required', 'integer', 'exists:ejercicios,id'],
            'huecos.*.*.ejercicios.*.detalle' => ['nullable', 'string', 'max:500'],
            'huecos.*.*.ejercicios.*.negrita' => ['boolean'],
        ];
    }

    /**
     * Comprobaciones que dependen de varios campos a la vez.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $fin = (int) $this->input('semana_inicio') + (int) $this->input('num_semanas') - 1;
                if ($fin > Planificacion::ULTIMA_SEMANA) {
                    $validator->errors()->add('num_semanas', "La planificación acabaría en la semana {$fin} y el Excel llega hasta la ".Planificacion::ULTIMA_SEMANA.'.');
                }

                $totalHuecos = count($this->input('huecos.activacion', [])) + count($this->input('huecos.principal', []));
                if ($totalHuecos === 0) {
                    $validator->errors()->add('huecos', 'Añade al menos una línea a la activación o a la parte principal.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $lineas = Planificacion::LINEAS_POR_SESION;

        return [
            'huecos.required' => 'No se han recibido los ejercicios de la planificación.',
            'huecos.array' => 'No se han recibido los ejercicios de la planificación.',
            'huecos.activacion.max' => "La activación tiene más de {$lineas} líneas: no caben en la hoja del Excel.",
            'huecos.principal.max' => "La parte principal tiene más de {$lineas} líneas: no caben en la hoja del Excel.",
            'huecos.*.*.tipo.*' => 'Hay una línea de un tipo desconocido.',
            'huecos.*.*.texto.required_if' => 'Hay un texto fijo vacío: escribe el texto o quita la línea.',
            'huecos.*.*.texto.max' => 'Un texto fijo no puede tener más de 500 caracteres.',
            'huecos.*.*.ejercicios.required_if' => 'Hay una línea de ejercicios vacía: añade algún ejercicio o quita la línea.',
            'huecos.*.*.ejercicios.*.ejercicio_id.*' => 'Hay un ejercicio que no está en el catálogo.',
            'huecos.*.*.ejercicios.*.detalle.max' => 'Las series e indicaciones de un ejercicio no pueden tener más de 500 caracteres.',
        ];
    }

    /**
     * Huecos validados en el formato que se guarda: lista de [parte, posicion, tipo, texto, negrita, ejercicios].
     *
     * @return list<array{parte: string, posicion: int, tipo: string, texto: ?string, negrita: bool, ejercicios: list<array{orden: int, ejercicio_id: int, detalle: ?string, negrita: bool}>}>
     */
    public function huecos(): array
    {
        $huecos = [];

        foreach (ParteSesion::cases() as $parte) {
            foreach ($this->validated("huecos.{$parte->value}", []) as $indice => $hueco) {
                $tipo = TipoHueco::from($hueco['tipo']);
                $ejercicios = [];

                if ($tipo === TipoHueco::Ejercicios) {
                    foreach ($hueco['ejercicios'] as $i => $item) {
                        $detalle = trim($item['detalle'] ?? '');
                        $ejercicios[] = [
                            'orden' => $i + 1,
                            'ejercicio_id' => (int) $item['ejercicio_id'],
                            'detalle' => $detalle === '' ? null : $detalle,
                            'negrita' => (bool) ($item['negrita'] ?? false),
                        ];
                    }
                }

                $huecos[] = [
                    'parte' => $parte->value,
                    'posicion' => $indice + 1,
                    'tipo' => $tipo->value,
                    // El texto y su negrita solo se guardan en los huecos de texto fijo
                    'texto' => $tipo === TipoHueco::Texto ? trim($hueco['texto']) : null,
                    'negrita' => $tipo === TipoHueco::Texto && ($hueco['negrita'] ?? false),
                    'ejercicios' => $ejercicios,
                ];
            }
        }

        return $huecos;
    }
}
