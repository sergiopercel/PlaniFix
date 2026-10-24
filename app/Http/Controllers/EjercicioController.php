<?php

namespace App\Http\Controllers;

use App\Models\Ejercicio;
use Illuminate\Http\Request;

class EjercicioController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $ejercicios = Ejercicio::orderBy('zona_articular')->orderBy('nombre')->get();
        return view('ejercicios.index', compact('ejercicios'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $zonasArticulares = [
            'cabeza_cuello' => 'Cabeza / Cuello',
            'hombros' => 'Hombros',
            'codos' => 'Codos',
            'munecas' => 'Muñecas',
            'mano' => 'Mano',
            'torax' => 'Tórax',
            'lumbar' => 'Lumbar',
            'lumbopelvico' => 'Lumbopélvico',
            'cadera' => 'Cadera',
            'rodilla' => 'Rodilla',
            'tobillo' => 'Tobillo',
            'pie' => 'Pie',
        ];

        return view('ejercicios.create', compact('zonasArticulares'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:150',
            'zona_articular' => 'required|in:cabeza_cuello,hombros,codos,munecas,mano,torax,lumbar,lumbopelvico,cadera,rodilla,tobillo,pie',
            'descripcion' => 'nullable|string',
        ]);

        Ejercicio::create($request->all());

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio creado correctamente.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Ejercicio $ejercicio)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ejercicio $ejercicio)
    {
        $zonasArticulares = [
            'cabeza_cuello' => 'Cabeza / Cuello',
            'hombros' => 'Hombros',
            'codos' => 'Codos',
            'munecas' => 'Muñecas',
            'mano' => 'Mano',
            'torax' => 'Tórax',
            'lumbar' => 'Lumbar',
            'lumbopelvico' => 'Lumbopélvico',
            'cadera' => 'Cadera',
            'rodilla' => 'Rodilla',
            'tobillo' => 'Tobillo',
            'pie' => 'Pie',
        ];

        return view('ejercicios.edit', compact('ejercicio', 'zonasArticulares'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Ejercicio $ejercicio)
    {
        $request->validate([
        'nombre' => 'required|string|max:150',
        'zona_articular' => 'required|in:cabeza_cuello,hombros,codos,munecas,mano,torax,lumbar,lumbopelvico,cadera,rodilla,tobillo,pie',
        'descripcion' => 'nullable|string',
    ]);

    $ejercicio->update($request->all());

    return redirect()->route('ejercicios.index')->with('success', 'Ejercicio actualizado correctamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Ejercicio $ejercicio)
    {
        $ejercicio->delete();

    return redirect()->route('ejercicios.index')->with('success', 'Ejercicio eliminado correctamente.');
    }
}
