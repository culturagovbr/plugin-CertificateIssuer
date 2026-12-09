<?php

// Montado como zz-certificate-issuer.d pelo tests/docker-compose.yml. A lista
// base é repetida por inteiro: a configuração é montada com array_merge.
return [
    'plugins' => [
        'MultipleLocalAuth',
        'AdminLoginAsUser',
        'RecreatePCacheOnLogin',
        'SpamDetector',
        'CertificateIssuer',
    ]
];
