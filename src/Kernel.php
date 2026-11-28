<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        date_default_timezone_set('UTC');
        // Floats : plus court nombre qui se relit à l'identique. Sans cela, `precision` (14 par défaut) tronque
        // les valeurs à l'écriture SQL (PDO les convertit en chaîne) et `serialize_precision` à la sortie JSON.
        ini_set('precision', '-1');
        ini_set('serialize_precision', '-1');
        parent::boot();
    }
}
