<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    certificate-issuer-block-form
    certificate-issuer-design-transfer
    certificate-issuer-preview
    entity-file
    mc-alert
    mc-confirm-button
    mc-icon
    mc-toggle
');
?>
<div class="certificate-issuer">
    <header class="certificate-issuer__header">
        <div class="certificate-issuer__heading">
            <h2>
                <?= i::__('Certificado das inscrições') ?>
                <span class="certificate-issuer__badge" :class="{ 'certificate-issuer__badge--on': certificate.enabled }">
                    {{ certificate.enabled ? text('habilitado') : text('desabilitado') }}
                </span>
            </h2>
            <p><?= i::__('Monte o certificado em PDF que cada inscrito baixa pela própria inscrição, com os dados do formulário.') ?></p>
        </div>
        <div class="certificate-issuer__header-actions">
            <a class="button button--primary-outline button--icon" :href="options.previewUrl" target="_blank" rel="noopener" :title="text('previaAjuda')">
                <mc-icon name="download"></mc-icon> <?= i::__('Prévia em PDF') ?>
            </a>
            <button type="button" class="button button--primary button--icon" :disabled="saving || !dirty || missingPhase || missingStatus" @click="save()">
                <mc-icon name="check"></mc-icon> {{ saving ? text('salvando') : text('salvar') }}
            </button>
            <small v-if="missingPhase" class="certificate-issuer__header-note certificate-issuer__error" role="status"><?= i::__('Escolha a fase que vale para a emissão para salvar.') ?></small>
            <small v-else-if="missingStatus" class="certificate-issuer__header-note certificate-issuer__error" role="status"><?= i::__('Escolha ao menos um status para salvar.') ?></small>
            <small v-else-if="dirty" class="certificate-issuer__header-note" role="status"><?= i::__('A prévia em PDF mostra a última versão salva.') ?></small>
        </div>
    </header>

    <certificate-issuer-design-transfer :entity="entity" :options="options" :dirty="dirty"></certificate-issuer-design-transfer>

    <mc-alert v-if="dirty" type="warning">
        <?= i::__('Há alterações no certificado que ainda não foram salvas. Use o botão "Salvar certificado".') ?>
    </mc-alert>

    <section class="certificate-issuer__section">
        <div class="certificate-issuer__section-title">
            <span class="certificate-issuer__step">1</span>
            <div>
                <h3><?= i::__('Regras de emissão') ?></h3>
                <p><?= i::__('Quem recebe o certificado e a partir de quando.') ?></p>
            </div>
        </div>

        <div class="certificate-issuer__field certificate-issuer__field--toggle">
            <mc-toggle v-model="certificate.enabled" label="<?= i::esc_attr__('Emitir certificado nesta oportunidade') ?>"></mc-toggle>
            <small><?= i::__('Quando desligado, ninguém baixa o certificado, nem o gestor.') ?></small>
        </div>

        <div class="certificate-issuer__field">
            <label class="certificate-issuer__label" for="certificate-issuer-phase"><?= i::__('Fase que vale para a emissão') ?></label>
            <select id="certificate-issuer-phase" v-model="certificate.phase">
                <option v-for="phase in options.phases" :key="phase.value" :value="phase.value">{{ phase.label }}</option>
            </select>
            <small><?= i::__('O certificado sai depois que o resultado desta fase é publicado.') ?></small>
            <small v-if="!issuingPhase" class="certificate-issuer__error"><?= i::__('A fase escolhida não existe mais nesta oportunidade. Escolha outra: até lá, nenhum inscrito baixa o certificado.') ?></small>
        </div>

        <div class="certificate-issuer__field">
            <span class="certificate-issuer__label"><?= i::__('Status da inscrição nessa fase que dão direito ao certificado') ?></span>
            <div class="certificate-issuer__chips">
                <button v-for="status in statuses"
                    :key="status.value"
                    type="button"
                    class="certificate-issuer__chip"
                    :class="{ 'certificate-issuer__chip--on': certificate.statuses.includes(status.value) }"
                    :aria-pressed="certificate.statuses.includes(status.value)"
                    @click="toggleStatus(status.value)">
                    <mc-icon v-if="certificate.statuses.includes(status.value)" name="check"></mc-icon>
                    {{ status.label }}
                </button>
            </div>
            <small v-if="!certificate.statuses.length" class="certificate-issuer__error"><?= i::__('Escolha ao menos um status.') ?></small>
        </div>

        <mc-alert v-if="issuingPhase && !issuingPhase.published" type="helper">
            {{ text('faseNaoPublicada', { fase: issuingPhase.label }) }}
        </mc-alert>
    </section>

    <section class="certificate-issuer__section">
        <div class="certificate-issuer__section-title">
            <span class="certificate-issuer__step">2</span>
            <div>
                <h3><?= i::__('Página, arte e imagens') ?></h3>
                <p><?= i::__('A arte ocupa a página inteira. Logos, assinaturas digitalizadas e outros elementos entram pela galeria de imagens.') ?></p>
            </div>
        </div>

        <div class="certificate-issuer__row">
            <div class="certificate-issuer__field">
                <span class="certificate-issuer__label"><?= i::__('Orientação (A4)') ?></span>
                <div class="certificate-issuer__segmented">
                    <button type="button" :class="{ active: certificate.orientation === 'landscape' }" :aria-pressed="certificate.orientation === 'landscape'" @click="certificate.orientation = 'landscape'">
                        <span class="certificate-issuer__page-icon certificate-issuer__page-icon--landscape"></span> <?= i::__('Paisagem') ?>
                    </button>
                    <button type="button" :class="{ active: certificate.orientation === 'portrait' }" :aria-pressed="certificate.orientation === 'portrait'" @click="certificate.orientation = 'portrait'">
                        <span class="certificate-issuer__page-icon certificate-issuer__page-icon--portrait"></span> <?= i::__('Retrato') ?>
                    </button>
                </div>
            </div>

            <div class="certificate-issuer__field certificate-issuer__field--grow">
                <label class="certificate-issuer__label" for="certificate-issuer-file-name"><?= i::__('Nome do arquivo baixado') ?></label>
                <div class="certificate-issuer__suffix">
                    <input id="certificate-issuer-file-name" type="text" v-model="certificate.fileName">
                    <span>.pdf</span>
                </div>
                <small><?= i::__('Aceita campos, como {inscricao.numero}.') ?></small>
            </div>
        </div>

        <div class="certificate-issuer__field">
            <span class="certificate-issuer__label"><?= i::__('Arte de fundo') ?></span>
            <div class="certificate-issuer__upload">
                <div class="certificate-issuer__thumb" :style="{ aspectRatio: page.width + ' / ' + page.height }">
                    <img v-if="background" :src="background" alt="">
                    <mc-icon v-else name="image"></mc-icon>
                </div>
                <div class="certificate-issuer__upload-info">
                    <p><?= i::__('PNG ou JPG em A4 na orientação escolhida, sem os textos variáveis. Recomendado: 3508 × 2480 px (paisagem) ou 2480 × 3508 px (retrato). PNG maior que isso deixa o PDF mais lento: prefira JPG.') ?></p>
                    <entity-file
                        :entity="entity"
                        :group-name="options.fileGroup"
                        title-modal="<?= i::esc_attr__('Enviar arte de fundo') ?>"
                        editable></entity-file>
                </div>
            </div>
        </div>

        <div class="certificate-issuer__field">
            <span class="certificate-issuer__label"><?= i::__('Galeria de imagens') ?> <small>({{ images.length }}/{{ options.maxImages }})</small></span>
            <small><?= i::__('PNG (de preferência com fundo transparente) ou JPG. Use nos blocos de imagem e de assinatura.') ?></small>
            <div class="certificate-issuer__gallery">
                <figure v-for="image in images" :key="image.id" class="certificate-issuer__gallery-item">
                    <div class="certificate-issuer__gallery-thumb"><img :src="image.url" alt=""></div>
                    <figcaption :title="image.description || image.name">{{ image.description || image.name }}</figcaption>
                    <mc-confirm-button @confirm="image.delete()">
                        <template #button="modal">
                            <button type="button" class="certificate-issuer__gallery-remove" title="<?= i::esc_attr__('Excluir imagem') ?>" @click="modal.open()"><mc-icon name="trash"></mc-icon></button>
                        </template>
                        <template #message>
                            <?= i::__('Excluir esta imagem? Os blocos que a usam ficam sem imagem.') ?>
                        </template>
                    </mc-confirm-button>
                </figure>
                <label v-if="!galleryFull" class="certificate-issuer__gallery-add" :class="{ disabled: uploading }">
                    <input type="file" accept="image/png,image/jpeg" :disabled="uploading" @change="uploadImage">
                    <mc-icon :name="uploading ? 'loading' : 'upload'"></mc-icon>
                    <span>{{ uploading ? text('enviando') : text('enviarImagem') }}</span>
                </label>
            </div>
            <small v-if="galleryFull"><?= i::__('A galeria chegou ao limite. Exclua uma imagem para enviar outra.') ?></small>
        </div>
    </section>

    <section class="certificate-issuer__section">
        <div class="certificate-issuer__section-title">
            <span class="certificate-issuer__step">3</span>
            <div>
                <h3><?= i::__('Composição do certificado') ?></h3>
                <p><?= i::__('Adicione textos, assinaturas e imagens. Arraste os blocos na prévia para mover e use o canto inferior direito do bloco selecionado para redimensionar.') ?></p>
            </div>
        </div>

        <div class="certificate-issuer__editor">
            <certificate-issuer-preview
                ref="preview"
                :blocks="certificate.blocks"
                :selected="selected"
                :page="page"
                :background="background"
                :images="images"
                :sample-values="sampleValues"
                :font-files="options.fontFiles"
                @select="selected = $event"></certificate-issuer-preview>

            <aside class="certificate-issuer__panel">
                <div class="certificate-issuer__panel-header">
                    <h4><?= i::__('Blocos') ?> <span>({{ certificate.blocks.length }})</span></h4>
                </div>
                <div class="certificate-issuer__add">
                    <button type="button" class="certificate-issuer__add-button" @click="addBlock('text')">
                        <mc-icon name="text"></mc-icon> <?= i::__('Texto') ?>
                    </button>
                    <button type="button" class="certificate-issuer__add-button" @click="addBlock('signature')">
                        <mc-icon name="edit"></mc-icon> <?= i::__('Assinatura') ?>
                    </button>
                    <button type="button" class="certificate-issuer__add-button" @click="addBlock('image')">
                        <mc-icon name="image"></mc-icon> <?= i::__('Imagem') ?>
                    </button>
                </div>

                <div v-if="!certificate.blocks.length" class="certificate-issuer__empty">
                    <p><?= i::__('Nenhum bloco ainda. Comece por um texto, uma assinatura ou uma imagem.') ?></p>
                </div>

                <ol v-else class="certificate-issuer__list">
                    <li v-for="(item, index) in certificate.blocks" :key="item._uid" :class="{ selected: index === selected }">
                        <button type="button" class="certificate-issuer__list-item" :aria-pressed="index === selected" @click="selected = index">
                            <span class="certificate-issuer__list-number">{{ index + 1 }}</span>
                            <span class="certificate-issuer__list-type">{{ blockTypeLabel(item) }}</span>
                            <span class="certificate-issuer__list-text">{{ blockLabel(item) }}</span>
                        </button>
                        <div class="certificate-issuer__list-actions">
                            <button type="button" :disabled="index === 0" @click="moveBlock(index, -1)" title="<?= i::esc_attr__('Subir') ?>"><mc-icon name="arrow-up"></mc-icon></button>
                            <button type="button" :disabled="index === certificate.blocks.length - 1" @click="moveBlock(index, 1)" title="<?= i::esc_attr__('Descer') ?>"><mc-icon name="arrow-down"></mc-icon></button>
                            <button type="button" @click="duplicateBlock(index)" title="<?= i::esc_attr__('Duplicar') ?>"><mc-icon name="copy"></mc-icon></button>
                            <button type="button" class="danger" @click="removeBlock(index)" title="<?= i::esc_attr__('Excluir') ?>"><mc-icon name="trash"></mc-icon></button>
                        </div>
                    </li>
                </ol>

                <certificate-issuer-block-form
                    v-if="block"
                    :block="block"
                    :title="text('tituloDoBloco', { tipo: blockTypeLabel(block), numero: selected + 1 })"
                    :options="options"
                    :images="images"
                    :gallery-full="galleryFull"
                    :uploading="uploading"
                    @toggle-ratio="toggleKeepRatio()"
                    @upload="uploadImage"></certificate-issuer-block-form>
            </aside>
        </div>
    </section>
</div>
