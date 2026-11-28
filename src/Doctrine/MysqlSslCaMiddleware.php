<?php

namespace App\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Active TLS (avec vérification du certificat) vers MySQL seulement si DATABASE_SSL_CA est renseigné. */
final class MysqlSslCaMiddleware implements Middleware
{
    public function __construct(
        #[Autowire('%env(default::DATABASE_SSL_CA)%')]
        private readonly ?string $caPath,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        $ca = $this->caPath;
        if (null === $ca || '' === $ca) {
            return $driver;
        }

        return new class($driver, $ca) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly string $ca)
            {
                parent::__construct($driver);
            }

            public function connect(array $params): Connection
            {
                if (\in_array($params['driver'] ?? null, ['pdo_mysql', null], true)) {
                    $params['driverOptions'][\PDO::MYSQL_ATTR_SSL_CA] = $this->ca;
                }

                return parent::connect($params);
            }
        };
    }
}
