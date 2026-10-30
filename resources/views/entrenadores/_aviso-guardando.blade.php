<script>
    // Desactiva el botón al enviar. Si cambia la carpeta de kDrive se sincronizan los alumnos (unos segundos), y se avisa.
    function avisarGuardando(formulario) {
        const boton = formulario.querySelector('button[type="submit"]');
        const carpeta = formulario.querySelector('#kdrive_folder_id');
        const sincroniza = carpeta !== null && carpeta.value !== carpeta.dataset.inicial;

        boton.disabled = true;
        boton.textContent = sincroniza ? 'Guardando y sincronizando alumnos...' : 'Guardando...';
    }
</script>
