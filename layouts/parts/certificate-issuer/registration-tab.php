<?php
/**
 * Aba "Certificado" da inscrição, exibida para quem pode baixá-lo.
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 * @var string $downloadUrl
 */

use MapasCulturais\i;

$this->import('
    mc-icon
    mc-tab
');
?>
<mc-tab label="<?= i::esc_attr__('Certificado') ?>" slug="certificate">
    <div class="registration__content certificate-issuer-download">
        <div class="certificate-issuer-download__card">
            <div class="certificate-issuer-download__icon">
                <mc-icon name="file"></mc-icon>
            </div>
            <div class="certificate-issuer-download__text">
                <h3><?= i::__('Seu certificado está disponível') ?></h3>
                <p><?= i::__('O documento é gerado em PDF com os dados desta inscrição e pode ser baixado sempre que precisar.') ?></p>
            </div>
            <a class="button button--primary button--icon certificate-issuer-download__button" href="<?= htmlspecialchars($downloadUrl, ENT_QUOTES) ?>">
                <mc-icon name="download"></mc-icon> <?= i::__('Baixar certificado') ?>
            </a>
        </div>
    </div>
</mc-tab>
