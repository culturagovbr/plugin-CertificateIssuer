<?php

use MapasCulturais\i;

$this->import('
    certificate-issuer-access
    mc-icon
');
?>

<div class="panel-page">
    <header class="panel-page__header">
        <div class="panel-page__header-title">
            <div class="title">
                <div class="title__icon primary__background">
                    <mc-icon name="certificate-issuer"></mc-icon>
                </div>
                <h1 class="title__title"><?= i::__('Emissor de certificados') ?></h1>
            </div>
        </div>
        <p class="panel-page__header-subtitle">
            <?= i::__('Oportunidades liberadas para criar e emitir certificados. Só as oportunidades desta lista mostram a aba Certificado aos gestores.') ?>
        </p>
    </header>

    <certificate-issuer-access></certificate-issuer-access>
</div>
