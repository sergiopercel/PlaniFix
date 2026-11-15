import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig(({ mode }) => {
    // Solo se leen las variables VITE_* del .env.
    const env = loadEnv(mode, process.cwd(), 'VITE_');

    // Color principal de la marca: Bootstrap calcula botones, enlaces, foco... al compilar a partir de $primary.
    // Se valida que sea un color hexadecimal porque se inyecta tal cual en el código Sass.
    const colorPrimario = env.VITE_MARCA_COLOR_PRIMARIO ?? '';
    const colorValido = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(colorPrimario);

    return {
        plugins: [
            laravel({
                // editor-planificacion.js solo se carga en la pantalla del editor de planificaciones.
                input: ['resources/sass/app.scss', 'resources/js/app.js', 'resources/js/editor-planificacion.js'],
                refresh: true,
            }),
        ],
        css: {
            preprocessorOptions: {
                scss: {
                    additionalData: colorValido ? `$primary: ${colorPrimario};\n` : '',
                    // Bootstrap 5.3 aún usa @import y funciones de color antiguas que Sass marca como obsoletas.
                    quietDeps: true,
                    silenceDeprecations: ['import', 'color-functions', 'global-builtin'],
                },
            },
        },
    };
});
