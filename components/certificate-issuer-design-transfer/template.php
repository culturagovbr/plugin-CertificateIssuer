<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
    mc-icon
    mc-modal
');
?>
<div class="certificate-issuer__transfer">
    <p><?= i::__('Leve este design para outra oportunidade com o arquivo zip.') ?></p>
    <div class="certificate-issuer__transfer-actions">
        <a class="button button--primary-outline button--sm button--icon" :href="options.exportUrl" title="<?= i::esc_attr__('Baixa o design já salvo') ?>">
            <mc-icon name="download"></mc-icon> <?= i::__('Exportar design') ?>
        </a>
        <label class="button button--primary-outline button--sm button--icon certificate-issuer__transfer-upload" :class="{ disabled: unsaved || checking }">
            <input type="file" accept=".zip,application/zip" :disabled="unsaved || checking" @change="check">
            <mc-icon :name="checking ? 'loading' : 'upload'"></mc-icon> <?= i::__('Importar design') ?>
        </label>
    </div>
    <small v-if="unsaved" role="status"><?= i::__('Salve as alterações antes de importar um design.') ?></small>

    <mc-modal ref="modal" title="<?= i::esc_attr__('Importar design') ?>" :close-button="!importing" :esc-to-close="!importing" :click-to-close="!importing" @close="reset()">
        <template #default>
            <div v-if="summary" class="certificate-issuer__transfer-summary">
                <p>{{ contents }}</p>

                <mc-alert type="danger">{{ removals }}</mc-alert>

                <mc-alert v-if="summary.missingFields.length" type="warning">
                    <?= i::__('Estes campos não existem nesta oportunidade e saem em branco no certificado; troque-os depois da importação:') ?>
                    <code v-for="field in summary.missingFields" :key="field">{{ '{' + field + '}' }}</code>
                </mc-alert>

                <p><?= i::__('As regras de emissão desta oportunidade não mudam.') ?></p>
            </div>
        </template>

        <template #actions="modal">
            <button type="button" class="button button--text" :disabled="importing" @click="modal.close()"><?= i::__('Cancelar') ?></button>
            <button type="button" class="button button--primary" @click="importDesign(modal)"><?= i::__('Substituir o design') ?></button>
        </template>
    </mc-modal>
</div>
