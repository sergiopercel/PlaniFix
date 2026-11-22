<?php

namespace App\Services;

use App\Enums\ParteSesion;
use App\Exceptions\ExcelPlanificacionException;
use App\Models\Planificacion;
use App\Support\LineaSesion;
use App\Support\SesionPlanificada;
use DOMDocument;
use DOMElement;
use ZipArchive;

/**
 * Lee y escribe las sesiones en el Excel de planificación de un alumno (una copia local del .xlsx).
 *
 * Un .xlsx es un ZIP con archivos XML dentro. Aquí se modifica SOLO el XML de las hojas "Semana N" afectadas
 * (y styles.xml si hace falta una negrita): el resto del archivo se conserva byte a byte. Se hace así, y no con
 * PhpSpreadsheet, porque PhpSpreadsheet reescribe el archivo entero y pierde las macros de OnlyOffice
 * (xl/jsaProject.bin) que usan los entrenadores (comprobado en una prueba de concepto).
 *
 * Qué se toca en cada hoja de semana:
 *   - Columna A (activación) y columna E (parte principal) de las filas del bloque de cada sesión planificada.
 *   - El ancho de las columnas D y G (las últimas de las celdas combinadas A:D y E:G), solo para ensancharlas.
 * Nada más: las demás columnas (donde anotan los entrenadores) y los demás bloques no se modifican.
 */
class ExcelPlanificacion
{
    /** Primera fila de ejercicios de cada bloque de sesión. El 5.º no sigue el patrón de los otros (va 2 filas más abajo). */
    public const PRIMERA_FILA = [1 => 6, 2 => 29, 3 => 52, 4 => 75, 5 => 100];

    /** Columna donde se escribe cada parte, y última columna de su celda combinada (la que se ensancha). */
    private const COLUMNAS = [
        'activacion' => ['texto' => 'A', 'ancho' => 'D'],
        'principal' => ['texto' => 'E', 'ancho' => 'G'],
    ];

    /** Color (ámbar, en formato ARGB) de la pestaña de la semana en la que toca volver a planificar. */
    public const COLOR_MARCA = 'FFFFC000';

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_RELACIONES = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const ANCHO_POR_DEFECTO = 8.43;

    private const ANCHO_MAXIMO = 255;   // límite de Excel

    /**
     * Excel mide el ancho de columna en caracteres de la fuente Normal del libro (en la plantilla, Calibri 11),
     * pero las celdas de las sesiones están en Poppins 11, bastante más ancha: cada letra ocupa en torno a un
     * 20-25 % más. Se usa un factor algo generoso: es mejor que sobre un poco de ancho a que se corte el texto.
     */
    private const FACTOR_FUENTE = 1.25;

    private ZipArchive $zip;

    private bool $abierto = false;

    /** @var array<int, string> número de semana → ruta del XML de su hoja dentro del ZIP */
    private array $hojas = [];

    /** @var array<string, DOMDocument> hojas ya cargadas, por su ruta */
    private array $documentos = [];

    /** @var array<string, array<int, DOMElement>> filas de cada hoja, por número de fila */
    private array $filas = [];

    /** @var array<string, true> rutas de las hojas modificadas */
    private array $modificadas = [];

    private ?DOMDocument $estilos = null;

    private bool $estilosModificados = false;

    /** @var array<string, int> estilos con/sin negrita ya resueltos: "estilo|negrita" → estilo */
    private array $estilosResueltos = [];

    /** @var list<string>|null textos compartidos del libro (sharedStrings.xml) */
    private ?array $cadenas = null;

    /**
     * @throws ExcelPlanificacionException
     */
    public function __construct(string $ruta)
    {
        $this->zip = new ZipArchive;

        if ($this->zip->open($ruta) !== true) {
            throw ExcelPlanificacionException::noSePuedeAbrir();
        }

        $this->abierto = true;

        if ($this->zip->locateName('xl/workbook.xml') === false) {
            throw ExcelPlanificacionException::noSePuedeAbrir();
        }

        $this->localizarHojas();
    }

    /**
     * Números de las semanas que tienen hoja en el libro, ordenados.
     *
     * @return list<int>
     */
    public function semanas(): array
    {
        $semanas = array_keys($this->hojas);
        sort($semanas);

        return $semanas;
    }

    /**
     * Semanas con la pestaña coloreada: las marca la macro antigua o PlaniFix en la última semana planificada
     * (aunque un entrenador también puede colorear alguna a mano).
     *
     * @return list<int>
     */
    public function semanasMarcadas(): array
    {
        $marcadas = [];

        foreach ($this->semanas() as $semana) {
            $color = $this->hoja($this->hojas[$semana])->getElementsByTagNameNS(self::NS, 'tabColor')->item(0);

            if ($color) {
                $marcadas[] = $semana;
            }
        }

        return $marcadas;
    }

    /**
     * Semanas con algo escrito en la activación o la parte principal de alguna sesión.
     *
     * @return list<int>
     */
    public function semanasConContenido(): array
    {
        $conContenido = [];

        foreach ($this->semanas() as $semana) {
            for ($sesion = 1; $sesion <= Planificacion::MAX_SESIONES_SEMANA; $sesion++) {
                $contenido = $this->contenido($semana, $sesion);

                if ($contenido['activacion'] !== [] || $contenido['principal'] !== []) {
                    $conContenido[] = $semana;
                    break;
                }
            }
        }

        return $conContenido;
    }

    /**
     * Texto que hay ahora en las celdas del bloque de una sesión (solo las líneas con contenido).
     *
     * @return array{activacion: array<int, string>, principal: array<int, string>} línea (desde 1) → texto
     *
     * @throws ExcelPlanificacionException
     */
    public function contenido(int $semana, int $sesion): array
    {
        $ruta = $this->rutaDeLaSemana($semana);
        $primeraFila = $this->primeraFila($sesion);
        $contenido = [];

        foreach (self::COLUMNAS as $parte => $columnas) {
            $contenido[$parte] = [];

            for ($linea = 1; $linea <= Planificacion::LINEAS_POR_SESION; $linea++) {
                $celda = $this->celda($ruta, $columnas['texto'], $primeraFila + $linea - 1, crear: false);
                $texto = $celda ? trim($this->textoDe($celda)) : '';

                if ($texto !== '') {
                    $contenido[$parte][$linea] = $texto;
                }
            }
        }

        return $contenido;
    }

    /**
     * Escribe las sesiones en sus hojas. En cada bloque se escriben las líneas de la sesión y se vacía el resto
     * de sus 21 filas (en las columnas A y E), para que no queden restos de una planificación anterior.
     * Los cambios no llegan al archivo hasta llamar a guardar().
     *
     * @param  list<SesionPlanificada>  $sesiones
     *
     * @throws ExcelPlanificacionException
     */
    public function escribir(array $sesiones): void
    {
        // Antes de tocar nada se comprueba que todas las sesiones caben: o se escribe todo o nada.
        foreach ($sesiones as $sesion) {
            $this->rutaDeLaSemana($sesion->semana);
            $this->primeraFila($sesion->sesion);
        }

        $anchos = [];   // ruta → parte → ancho necesario para el texto más largo

        foreach ($sesiones as $sesion) {
            $ruta = $this->rutaDeLaSemana($sesion->semana);
            $primeraFila = $this->primeraFila($sesion->sesion);

            foreach (ParteSesion::cases() as $parte) {
                $lineas = $parte === ParteSesion::Activacion ? $sesion->activacion : $sesion->principal;

                for ($linea = 1; $linea <= Planificacion::LINEAS_POR_SESION; $linea++) {
                    $contenido = $lineas[$linea] ?? LineaSesion::blanca();
                    $celda = $this->celda($ruta, self::COLUMNAS[$parte->value]['texto'], $primeraFila + $linea - 1);

                    $this->escribirCelda($celda, $contenido);

                    $anchos[$ruta][$parte->value] = max($anchos[$ruta][$parte->value] ?? 0, $this->anchoNecesario($contenido));
                }
            }

            $this->modificadas[$ruta] = true;
        }

        foreach ($anchos as $ruta => $porParte) {
            foreach ($porParte as $parte => $ancho) {
                $this->ensanchar($ruta, self::COLUMNAS[$parte]['texto'], self::COLUMNAS[$parte]['ancho'], $ancho);
            }
        }
    }

    /**
     * Marca con un color la pestaña de la semana en la que tocará hacer la siguiente planificación, y quita esa
     * marca de las demás semanas (por si se ha replanificado). Solo se quitan las marcas puestas por PlaniFix
     * (las de su color): si un entrenador ha coloreado otra pestaña a mano, no se toca.
     *
     * @throws ExcelPlanificacionException
     */
    public function marcarSiguientePlanificacion(int $semana): void
    {
        $this->rutaDeLaSemana($semana);

        foreach ($this->hojas as $numero => $ruta) {
            $documento = $this->hoja($ruta);
            $propiedades = $documento->getElementsByTagNameNS(self::NS, 'sheetPr')->item(0);
            $color = $propiedades?->getElementsByTagNameNS(self::NS, 'tabColor')->item(0);
            $marcada = $color?->getAttribute('rgb') === self::COLOR_MARCA;

            if ($numero !== $semana) {
                if ($marcada) {
                    $propiedades->removeChild($color);
                    $this->modificadas[$ruta] = true;
                }

                continue;
            }

            if ($marcada) {
                continue;
            }

            // <sheetPr> es el primer elemento de la hoja y <tabColor> el primero de <sheetPr>
            if (! $propiedades) {
                $propiedades = $documento->createElementNS(self::NS, 'sheetPr');
                $documento->documentElement->insertBefore($propiedades, $documento->documentElement->firstChild);
            }
            if (! $color) {
                $color = $documento->createElementNS(self::NS, 'tabColor');
                $propiedades->insertBefore($color, $propiedades->firstChild);
            }
            foreach (['theme', 'indexed', 'tint', 'auto'] as $atributo) {
                $color->removeAttribute($atributo);   // un color anterior definido de otra forma
            }
            $color->setAttribute('rgb', self::COLOR_MARCA);
            $this->modificadas[$ruta] = true;
        }
    }

    /**
     * Guarda en el archivo las hojas modificadas (y los estilos, si se añadió alguno) y lo cierra.
     *
     * @throws ExcelPlanificacionException
     */
    public function guardar(): void
    {
        foreach (array_keys($this->modificadas) as $ruta) {
            $this->zip->addFromString($ruta, $this->documentos[$ruta]->saveXML());
        }

        if ($this->estilosModificados) {
            $this->zip->addFromString('xl/styles.xml', $this->estilos->saveXML());
        }

        $this->abierto = false;

        // @: si falla, se informa con la excepción y no con el aviso de PHP
        if (! @$this->zip->close()) {
            throw ExcelPlanificacionException::noSePuedeGuardar();
        }
    }

    /**
     * Cierra el archivo sin guardar nada (lo escrito con escribir() y no guardado se descarta).
     * Mientras el archivo está abierto, Windows no deja sobrescribirlo ni borrarlo.
     */
    public function cerrar(): void
    {
        if ($this->abierto) {
            $this->abierto = false;
            @$this->zip->close();
        }
    }

    /** Por si se olvida cerrarlo: al destruirse el objeto no queda el archivo bloqueado. */
    public function __destruct()
    {
        $this->cerrar();
    }

    // ---------------------------------------------------------------------------------------------------------
    // Hojas
    // ---------------------------------------------------------------------------------------------------------

    /**
     * Relaciona cada hoja "Semana N" con su archivo XML: workbook.xml da el nombre y un identificador (r:id),
     * y workbook.xml.rels dice a qué archivo corresponde ese identificador.
     */
    private function localizarHojas(): void
    {
        $archivos = [];
        foreach ($this->xml('xl/_rels/workbook.xml.rels')->getElementsByTagName('Relationship') as $relacion) {
            // El destino puede venir como "worksheets/sheet5.xml" o como "/xl/worksheets/sheet5.xml"
            $archivos[$relacion->getAttribute('Id')] = 'xl/'.preg_replace('#^/?(xl/)?#', '', $relacion->getAttribute('Target'));
        }

        foreach ($this->xml('xl/workbook.xml')->getElementsByTagNameNS(self::NS, 'sheet') as $hoja) {
            // \s* al final: en los Excel del centro existe una hoja "Semana 47 " con un espacio de más
            if (preg_match('/^\s*Semana\s+(\d+)\s*$/iu', $hoja->getAttribute('name'), $coincidencia)) {
                $id = $hoja->getAttributeNS(self::NS_RELACIONES, 'id');

                if (isset($archivos[$id])) {
                    $this->hojas[(int) $coincidencia[1]] = $archivos[$id];
                }
            }
        }
    }

    private function rutaDeLaSemana(int $semana): string
    {
        return $this->hojas[$semana] ?? throw ExcelPlanificacionException::faltaLaSemana($semana);
    }

    private function primeraFila(int $sesion): int
    {
        return self::PRIMERA_FILA[$sesion] ?? throw ExcelPlanificacionException::sesionFueraDeLaHoja($sesion);
    }

    private function xml(string $ruta): DOMDocument
    {
        $contenido = $this->zip->getFromName($ruta);
        $documento = new DOMDocument;

        if ($contenido === false || ! @$documento->loadXML($contenido)) {
            throw ExcelPlanificacionException::noSePuedeAbrir();
        }

        return $documento;
    }

    private function hoja(string $ruta): DOMDocument
    {
        if (! isset($this->documentos[$ruta])) {
            $this->documentos[$ruta] = $this->xml($ruta);

            // Índice de filas por su número, para no recorrer la hoja en cada celda. Se recorren los hijos de
            // <sheetData> (las filas): con getElementsByTagNameNS el foreach se vuelve muy lento en hojas grandes.
            $this->filas[$ruta] = [];
            $datos = $this->documentos[$ruta]->getElementsByTagNameNS(self::NS, 'sheetData')->item(0);
            foreach ($datos?->childNodes ?? [] as $fila) {
                if ($fila instanceof DOMElement && $fila->localName === 'row') {
                    $this->filas[$ruta][(int) $fila->getAttribute('r')] = $fila;
                }
            }
        }

        return $this->documentos[$ruta];
    }

    // ---------------------------------------------------------------------------------------------------------
    // Celdas
    // ---------------------------------------------------------------------------------------------------------

    /**
     * Elemento <c> de una celda. Si no existe y $crear es true, se crea (junto con su fila) en su sitio:
     * en el XML las filas y las celdas tienen que ir ordenadas.
     */
    private function celda(string $ruta, string $columna, int $numeroFila, bool $crear = true): ?DOMElement
    {
        $documento = $this->hoja($ruta);
        $fila = $this->filas[$ruta][$numeroFila] ?? null;

        if (! $fila) {
            if (! $crear) {
                return null;
            }

            $fila = $documento->createElementNS(self::NS, 'row');
            $fila->setAttribute('r', (string) $numeroFila);

            $siguientes = array_filter(array_keys($this->filas[$ruta]), fn (int $n) => $n > $numeroFila);
            $datos = $documento->getElementsByTagNameNS(self::NS, 'sheetData')->item(0);
            $datos->insertBefore($fila, $siguientes ? $this->filas[$ruta][min($siguientes)] : null);

            $this->filas[$ruta][$numeroFila] = $fila;
        }

        $indice = self::indiceDeColumna($columna);

        foreach ($fila->childNodes as $celda) {
            if (! $celda instanceof DOMElement) {
                continue;
            }

            $indiceCelda = self::indiceDeColumna(preg_replace('/\d+/', '', $celda->getAttribute('r')));

            if ($indiceCelda === $indice) {
                return $celda;
            }

            if ($indiceCelda > $indice) {
                return $crear ? $fila->insertBefore($this->nuevaCelda($documento, $columna.$numeroFila), $celda) : null;
            }
        }

        return $crear ? $fila->appendChild($this->nuevaCelda($documento, $columna.$numeroFila)) : null;
    }

    private function nuevaCelda(DOMDocument $documento, string $referencia): DOMElement
    {
        $celda = $documento->createElementNS(self::NS, 'c');
        $celda->setAttribute('r', $referencia);

        return $celda;
    }

    /** "A" → 1, "Z" → 26, "AA" → 27… */
    private static function indiceDeColumna(string $columna): int
    {
        $indice = 0;
        foreach (str_split(strtoupper($columna)) as $letra) {
            $indice = $indice * 26 + ord($letra) - 64;
        }

        return $indice;
    }

    /**
     * Texto de una celda. Excel guarda los textos de tres formas: en la propia celda (inlineStr), como resultado
     * de una fórmula (str) o, lo más habitual, como un número que apunta a la lista de textos compartidos (s).
     */
    private function textoDe(DOMElement $celda): string
    {
        $tipo = $celda->getAttribute('t');

        if ($tipo === 'inlineStr') {
            $texto = '';
            foreach ($celda->getElementsByTagNameNS(self::NS, 't') as $fragmento) {
                $texto .= $fragmento->textContent;
            }

            return $texto;
        }

        $valor = $celda->getElementsByTagNameNS(self::NS, 'v')->item(0)?->textContent ?? '';

        return $tipo === 's' ? ($this->cadenas()[(int) $valor] ?? '') : $valor;
    }

    /**
     * @return list<string>
     */
    private function cadenas(): array
    {
        if ($this->cadenas === null) {
            $this->cadenas = [];

            if ($this->zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml('xl/sharedStrings.xml')->getElementsByTagNameNS(self::NS, 'si') as $cadena) {
                    // Un texto con varios formatos viene troceado en varios <t>: se unen
                    $texto = '';
                    foreach ($cadena->getElementsByTagNameNS(self::NS, 't') as $fragmento) {
                        $texto .= $fragmento->textContent;
                    }
                    $this->cadenas[] = $texto;
                }
            }
        }

        return $this->cadenas;
    }

    /**
     * Deja en la celda el texto de la línea (o la vacía) conservando su estilo (bordes, relleno, alineación).
     * El texto se guarda en la propia celda (inlineStr), así no hay que tocar la lista de textos compartidos.
     */
    private function escribirCelda(DOMElement $celda, LineaSesion $linea): void
    {
        while ($celda->firstChild) {
            $celda->removeChild($celda->firstChild);
        }

        $estilo = $this->estiloConNegrita((int) $celda->getAttribute('s'), $linea->negrita);
        if ($estilo !== (int) $celda->getAttribute('s')) {
            $celda->setAttribute('s', (string) $estilo);
        }

        if ($linea->esBlanca()) {
            $celda->removeAttribute('t');

            return;
        }

        $documento = $celda->ownerDocument;
        $texto = $documento->createElementNS(self::NS, 't');
        // createTextNode escapa solo los caracteres especiales de XML (&, <, >)
        $texto->appendChild($documento->createTextNode($linea->texto));
        // Sin esto Excel descartaría los espacios del principio y del final
        $texto->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');

        $contenedor = $documento->createElementNS(self::NS, 'is');
        $contenedor->appendChild($texto);

        $celda->setAttribute('t', 'inlineStr');
        $celda->appendChild($contenedor);
    }

    // ---------------------------------------------------------------------------------------------------------
    // Estilos (negrita)
    // ---------------------------------------------------------------------------------------------------------

    /**
     * Número del estilo igual al dado pero con la fuente en negrita (o sin ella).
     *
     * En Excel una celda no "tiene negrita": apunta a un estilo (xf) de la lista cellXfs, y ese estilo apunta a
     * una fuente de la lista fonts. Para poner negrita se necesita una fuente igual pero con <b/> y un estilo
     * igual pero que apunte a esa fuente. Si ya existen (de una escritura anterior) se reutilizan: así el
     * archivo no crece cada vez que se escribe.
     */
    private function estiloConNegrita(int $estilo, bool $negrita): int
    {
        $clave = "{$estilo}|".(int) $negrita;

        if (isset($this->estilosResueltos[$clave])) {
            return $this->estilosResueltos[$clave];
        }

        $this->estilos ??= $this->xml('xl/styles.xml');

        $fuentes = $this->estilos->getElementsByTagNameNS(self::NS, 'fonts')->item(0);
        $estilos = $this->estilos->getElementsByTagNameNS(self::NS, 'cellXfs')->item(0);
        $xf = $this->hijo($estilos, 'xf', $estilo);
        $fuente = $xf ? $this->hijo($fuentes, 'font', (int) $xf->getAttribute('fontId')) : null;

        if (! $xf || ! $fuente || $this->esNegrita($fuente) === $negrita) {
            return $this->estilosResueltos[$clave] = $estilo;
        }

        // Fuente igual pero con (o sin) negrita
        $nuevaFuente = $fuente->cloneNode(true);
        foreach (iterator_to_array($nuevaFuente->getElementsByTagNameNS(self::NS, 'b')) as $b) {
            $nuevaFuente->removeChild($b);
        }
        if ($negrita) {
            $nuevaFuente->insertBefore($this->estilos->createElementNS(self::NS, 'b'), $nuevaFuente->firstChild);
        }

        // Estilo igual pero apuntando a esa fuente
        $nuevoXf = $xf->cloneNode(true);
        $nuevoXf->setAttribute('fontId', (string) $this->indiceOAnadir($fuentes, 'font', $nuevaFuente));
        $nuevoXf->setAttribute('applyFont', '1');

        return $this->estilosResueltos[$clave] = $this->indiceOAnadir($estilos, 'xf', $nuevoXf);
    }

    private function esNegrita(DOMElement $fuente): bool
    {
        $b = $fuente->getElementsByTagNameNS(self::NS, 'b')->item(0);

        return $b !== null && ! in_array($b->getAttribute('val'), ['0', 'false'], true);
    }

    /** Hijo número $indice (desde 0) con esa etiqueta. */
    private function hijo(DOMElement $padre, string $etiqueta, int $indice): ?DOMElement
    {
        $actual = 0;
        foreach ($padre->childNodes as $hijo) {
            if ($hijo instanceof DOMElement && $hijo->localName === $etiqueta && $actual++ === $indice) {
                return $hijo;
            }
        }

        return null;
    }

    /**
     * Posición de un hijo idéntico a $nuevo dentro de la lista; si no hay ninguno, lo añade al final.
     * Dos elementos son idénticos si su XML normalizado (C14N) es el mismo.
     */
    private function indiceOAnadir(DOMElement $lista, string $etiqueta, DOMElement $nuevo): int
    {
        // Se añade para poder compararlo ya dentro del documento (con el mismo espacio de nombres que el resto)
        $lista->appendChild($nuevo);
        $buscado = $nuevo->C14N();

        $indice = 0;
        foreach ($lista->childNodes as $hijo) {
            if (! $hijo instanceof DOMElement || $hijo->localName !== $etiqueta) {
                continue;
            }

            if ($hijo !== $nuevo && $hijo->C14N() === $buscado) {
                $lista->removeChild($nuevo);   // ya existía uno igual: se reutiliza

                return $indice;
            }

            $indice++;
        }

        $lista->setAttribute('count', (string) $indice);
        $this->estilosModificados = true;

        return $indice - 1;
    }

    // ---------------------------------------------------------------------------------------------------------
    // Ancho de las columnas
    // ---------------------------------------------------------------------------------------------------------

    /** Ancho (en caracteres, la unidad de Excel) que necesita una línea para verse entera. */
    private function anchoNecesario(LineaSesion $linea): float
    {
        // La negrita ocupa algo más; +2 de margen para los bordes de la celda
        return $linea->esBlanca() ? 0 : mb_strlen($linea->texto) * self::FACTOR_FUENTE * ($linea->negrita ? 1.15 : 1.0) + 2;
    }

    /**
     * Ensancha la última columna de la celda combinada ($desde:$hasta) para que el conjunto mida al menos $ancho.
     * Nunca estrecha: en la hoja puede haber otros textos largos.
     */
    private function ensanchar(string $ruta, string $desde, string $hasta, float $ancho): void
    {
        $ultima = self::indiceDeColumna($hasta);
        $resto = 0;
        for ($columna = self::indiceDeColumna($desde); $columna < $ultima; $columna++) {
            $resto += $this->anchoDeColumna($ruta, $columna);
        }

        $necesario = min(self::ANCHO_MAXIMO, $ancho - $resto);

        if ($necesario > $this->anchoDeColumna($ruta, $ultima)) {
            $this->fijarAncho($ruta, $ultima, $necesario);
        }
    }

    private function anchoDeColumna(string $ruta, int $columna): float
    {
        foreach ($this->hoja($ruta)->getElementsByTagNameNS(self::NS, 'col') as $col) {
            if ((int) $col->getAttribute('min') <= $columna && $columna <= (int) $col->getAttribute('max') && $col->hasAttribute('width')) {
                return (float) $col->getAttribute('width');
            }
        }

        $formato = $this->hoja($ruta)->getElementsByTagNameNS(self::NS, 'sheetFormatPr')->item(0);

        return (float) ($formato?->getAttribute('defaultColWidth') ?: self::ANCHO_POR_DEFECTO);
    }

    /**
     * Fija el ancho de una columna. Los anchos se guardan en <cols> por rangos (<col min="3" max="7" …/>):
     * si la columna está dentro de un rango, se parte en "antes", la columna y "después".
     */
    private function fijarAncho(string $ruta, int $columna, float $ancho): void
    {
        $documento = $this->hoja($ruta);
        $cols = $documento->getElementsByTagNameNS(self::NS, 'cols')->item(0);

        if (! $cols) {
            // <cols> va justo antes de <sheetData>
            $cols = $documento->createElementNS(self::NS, 'cols');
            $datos = $documento->getElementsByTagNameNS(self::NS, 'sheetData')->item(0);
            $datos->parentNode->insertBefore($cols, $datos);
        }

        $nueva = null;
        $siguiente = null;   // primer rango que empieza después de la columna

        foreach (iterator_to_array($cols->childNodes) as $col) {
            if (! $col instanceof DOMElement) {
                continue;
            }

            $min = (int) $col->getAttribute('min');
            $max = (int) $col->getAttribute('max');

            if ($min > $columna) {
                $siguiente ??= $col;

                continue;
            }

            if ($max < $columna) {
                continue;
            }

            // La columna está en este rango: se parte conservando el resto de sus atributos (estilo, oculta…)
            $nueva = $col->cloneNode();
            if ($min < $columna) {
                $antes = $col->cloneNode();
                $antes->setAttribute('max', (string) ($columna - 1));
                $cols->insertBefore($antes, $col);
            }
            $cols->insertBefore($nueva, $col);
            if ($max > $columna) {
                $col->setAttribute('min', (string) ($columna + 1));
            } else {
                $cols->removeChild($col);
            }
        }

        if (! $nueva) {
            $nueva = $cols->insertBefore($documento->createElementNS(self::NS, 'col'), $siguiente);
        }

        $nueva->setAttribute('min', (string) $columna);
        $nueva->setAttribute('max', (string) $columna);
        $nueva->setAttribute('width', (string) round($ancho, 2));
        $nueva->setAttribute('customWidth', '1');

        $this->modificadas[$ruta] = true;
    }
}
