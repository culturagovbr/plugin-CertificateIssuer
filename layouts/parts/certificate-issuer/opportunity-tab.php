<?php
/**
 * Aba "Certificado" da edição da oportunidade.
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    certificate-issuer-config
    mc-tab
');
?>
<mc-tab cache key="certificate" label="<?= i::esc_attr__('Certificado') ?>" slug="certificate">
    <certificate-issuer-config :entity="entity"></certificate-issuer-config>
</mc-tab>
