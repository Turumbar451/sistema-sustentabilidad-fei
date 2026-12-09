const fechaInicio = document.getElementById('fechaInicio');
const fechaTermino = document.getElementById('fechaTermino');

if (fechaInicio && fechaTermino) {
    const actualizarFechaMinima = () => {
        fechaTermino.min = fechaInicio.value > fechaInicio.min
            ? fechaInicio.value
            : fechaInicio.min;
    };

    fechaInicio.addEventListener('change', actualizarFechaMinima);
    actualizarFechaMinima();
}
