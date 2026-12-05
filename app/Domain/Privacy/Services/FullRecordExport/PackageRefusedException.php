<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use RuntimeException;

/** La copia no cabe (tope por copia, tope total o reserva de disco). El mensaje es para la pantalla. */
final class PackageRefusedException extends RuntimeException {}
