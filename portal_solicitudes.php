<?php
// El portal se mudó a /gesifar/pedidos/ (más fácil de dictar y recordar).
// Este archivo queda solo para que los accesos directos viejos sigan funcionando.
header("Location: pedidos/", true, 301);
exit();
