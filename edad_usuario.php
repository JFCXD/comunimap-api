<?php
// DEFENSA: Comprueba el calendario real y calcula años cumplidos en la zona horaria de Bolivia.
// DEFENSA: Comprueba el formato y la fecha real antes de calcular si han transcurrido 18 años completos.
function cmUsuarioMayorDeEdad($fecha): bool {
    if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $fecha));
    if (!checkdate($m, $d, $y)) return false;
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/La_Paz'));
    $nacimiento = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('America/La_Paz'));
    return $nacimiento && $nacimiento <= $hoy && $nacimiento->diff($hoy)->y >= 18;
}
