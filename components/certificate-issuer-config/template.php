<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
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
            <button type="button" class="button button--primary button--icon" :disabled="saving || !dirty || missingStatus" @click="save()">
                <mc-icon name="check"></mc-icon> {{ saving ? text('salvando') : text('salvar') }}
            </button>
            <small v-if="missingStatus" class="certificate-issuer__header-note certificate-issuer__error" role="status"><?= i::__('Escolha ao menos um status para salvar.') ?></small>
            <small v-else-if="dirty" class="certificate-issuer__header-note" role="status"><?= i::__('A prévia em PDF mostra a última versão salva.') ?></small>
        </div>
    </header>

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
            <span class="certificate-issuer__label"><?= i::__('Status da inscrição na última fase que dão direito ao certificado') ?></span>
            <div class="certificate-issuer__chips">
                <button v-for="status in options.statuses"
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

        <mc-alert v-if="!options.lastPhasePublished" type="helper">
            <?= i::__('O resultado da última fase ainda não foi publicado: os inscritos só verão o certificado depois da publicação.') ?>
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
            <div class="certificate-issuer__canvas">
                <div ref="preview"
                    class="certificate-issuer__preview"
                    :class="{ 'certificate-issuer__preview--empty': !background }"
                    :style="{ aspectRatio: page.width + ' / ' + page.height }">
                    <img v-if="background" :src="background" class="certificate-issuer__background" alt="">
                    <span v-else class="certificate-issuer__preview-hint"><?= i::__('Envie a arte de fundo para ver o certificado completo') ?></span>
                    <div v-for="(item, index) in certificate.blocks"
                        :key="item._uid"
                        class="certificate-issuer__block"
                        :class="['certificate-issuer__block--' + item.type, { 'certificate-issuer__block--selected': index === selected }]"
                        :style="blockStyle(item)"
                        @pointerdown.prevent="startDrag($event, index)">
                        <span class="certificate-issuer__block-tag">{{ index + 1 }}</span>
                        <span v-if="index === selected" class="certificate-issuer__resize" title="<?= i::esc_attr__('Arraste para redimensionar') ?>" @pointerdown.stop.prevent="startDrag($event, index, 'resize')"></span>

                        <template v-if="item.type === 'image'">
                            <img v-if="imageUrl(item.fileId)" :src="imageUrl(item.fileId)" class="certificate-issuer__block-image" :class="{ 'certificate-issuer__block-image--free': !item.keepRatio }" alt="" draggable="false">
                            <span v-else class="certificate-issuer__block-placeholder"><mc-icon name="image"></mc-icon></span>
                        </template>

                        <template v-else-if="item.type === 'signature'">
                            <div :style="signatureAreaStyle(item)" class="certificate-issuer__signature-area">
                                <img v-if="imageUrl(item.fileId)" :src="imageUrl(item.fileId)" :style="signatureImageStyle(item)" alt="" draggable="false">
                            </div>
                            <div :style="signatureLineStyle(item)">
                                <div class="certificate-issuer__signature-name" v-html="renderText(item.name)"></div>
                                <div v-html="renderText(item.role)"></div>
                            </div>
                        </template>

                        <div v-else v-html="renderText(item.text)"></div>
                    </div>
                </div>
                <small><?= i::__('Prévia aproximada: os campos aparecem pelo título. Confira o resultado final em "Prévia em PDF".') ?></small>
            </div>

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

                <div v-if="block" class="certificate-issuer__form" :key="block._uid">
                    <h4>{{ text('tituloDoBloco', { tipo: blockTypeLabel(block), numero: selected + 1 }) }}</h4>

                    <fieldset v-if="block.type === 'text'">
                        <legend><?= i::__('Conteúdo') ?></legend>
                        <textarea ref="blockText" v-model="block.text" rows="5"></textarea>
                        <small><?= i::__('**texto** para negrito, _texto_ para itálico, Enter para quebrar a linha.') ?></small>
                    </fieldset>

                    <fieldset v-if="block.type === 'signature'">
                        <legend><?= i::__('Assinante') ?></legend>
                        <label class="certificate-issuer__stack"><?= i::__('Nome completo') ?><input ref="blockText" type="text" v-model="block.name"></label>
                        <label class="certificate-issuer__stack"><?= i::__('Cargo') ?><textarea v-model="block.role" rows="3"></textarea></label>
                        <small><?= i::__('Enter quebra a linha do cargo. O nome sai em negrito.') ?></small>
                    </fieldset>

                    <fieldset v-if="block.type !== 'image'">
                        <div class="certificate-issuer__insert">
                            <select v-model="placeholder" aria-label="<?= i::esc_attr__('Campo a inserir') ?>">
                                <option value=""><?= i::__('Inserir campo...') ?></option>
                                <optgroup v-for="group in placeholders" :key="group.group" :label="group.group">
                                    <option v-for="item in group.items" :key="item.key" :value="item.key">{{ item.label }}</option>
                                </optgroup>
                            </select>
                            <button type="button" class="button button--secondary button--sm" :disabled="!placeholder" @click="insertPlaceholder()"><?= i::__('Inserir') ?></button>
                        </div>
                    </fieldset>

                    <fieldset v-if="block.type === 'image' || block.type === 'signature'">
                        <legend v-if="block.type === 'image'"><?= i::__('Imagem') ?></legend>
                        <legend v-else><?= i::__('Imagem da assinatura (opcional)') ?></legend>
                        <div class="certificate-issuer__picker">
                            <button v-if="block.type === 'signature'" type="button" class="certificate-issuer__picker-item certificate-issuer__picker-none" :class="{ active: !block.fileId }" :aria-pressed="!block.fileId" @click="block.fileId = null">
                                <?= i::__('Sem imagem') ?>
                            </button>
                            <button v-for="image in images" :key="image.id" type="button" class="certificate-issuer__picker-item" :class="{ active: block.fileId === image.id }" :aria-pressed="block.fileId === image.id" :title="image.description || image.name" @click="block.fileId = image.id">
                                <img :src="image.url" alt="">
                            </button>
                            <label v-if="!galleryFull" class="certificate-issuer__picker-item certificate-issuer__picker-upload" :title="text('enviarImagem')">
                                <input type="file" accept="image/png,image/jpeg" :aria-label="text('enviarImagem')" :disabled="uploading" @change="uploadImage">
                                <mc-icon :name="uploading ? 'loading' : 'upload'"></mc-icon>
                            </label>
                        </div>
                        <label v-if="block.type === 'signature'" class="certificate-issuer__inline">
                            <?= i::__('Altura da área da imagem') ?>
                            <input type="number" min="3" max="60" step="1" v-bind="numberField('imageHeight')"> mm
                        </label>
                        <mc-toggle v-if="block.type === 'image'" :model-value="block.keepRatio" @update:model-value="toggleKeepRatio()" label="<?= i::esc_attr__('Manter proporção (desligado, a altura fica livre para esticar)') ?>"></mc-toggle>
                        <label v-if="block.type === 'image' && !block.keepRatio" class="certificate-issuer__inline">
                            <?= i::__('Altura') ?>
                            <input type="number" min="1" max="100" step="0.1" v-bind="numberField('height')"> <?= i::__('% da página') ?>
                        </label>
                        <label v-if="block.type === 'image'" class="certificate-issuer__inline">
                            <?= i::__('Opacidade') ?>
                            <input type="range" min="0.05" max="1" step="0.05" v-model.number="block.opacity">
                            {{ Math.round(block.opacity * 100) }}%
                        </label>
                    </fieldset>

                    <fieldset>
                        <legend><?= i::__('Posição e largura (% da página)') ?></legend>
                        <div class="certificate-issuer__grid certificate-issuer__grid--3">
                            <label><?= i::__('Esquerda') ?><input type="number" min="0" max="100" step="0.1" v-bind="numberField('x')"></label>
                            <label><?= i::__('Topo') ?><input type="number" min="0" max="100" step="0.1" v-bind="numberField('y')"></label>
                            <label><?= i::__('Largura') ?><input type="number" min="1" max="100" step="0.1" v-bind="numberField('width')"></label>
                        </div>
                    </fieldset>

                    <fieldset v-if="block.type !== 'image'">
                        <legend><?= i::__('Texto') ?></legend>
                        <div class="certificate-issuer__grid certificate-issuer__grid--2">
                            <label><?= i::__('Fonte') ?>
                                <select :value="block.fontFamily" @change="changeFont($event.target.value)" :style="{ fontFamily: cssFont(block.fontFamily) }">
                                    <optgroup v-for="group in fontGroups" :key="group.label" :label="group.label">
                                        <option v-for="name in group.fonts" :key="name" :value="name">{{ name }}</option>
                                    </optgroup>
                                </select>
                            </label>
                            <label><?= i::__('Tamanho (pt)') ?><input type="number" min="4" max="120" step="0.5" v-bind="numberField('fontSize')"></label>
                            <label><?= i::__('Cor') ?>
                                <span class="certificate-issuer__color">
                                    <input type="color" v-model="block.color">
                                    <code>{{ block.color }}</code>
                                </span>
                            </label>
                            <label v-if="block.type === 'text'"><?= i::__('Altura da linha') ?><input type="number" min="0.8" max="3" step="0.1" v-bind="numberField('lineHeight')"></label>
                        </div>

                        <div class="certificate-issuer__toolbar">
                            <div class="certificate-issuer__segmented certificate-issuer__segmented--icons" role="group" aria-label="<?= i::esc_attr__('Alinhamento') ?>">
                                <button v-for="align in (block.type === 'text' ? ['left', 'center', 'right', 'justify'] : ['left', 'center', 'right'])"
                                    :key="align"
                                    type="button"
                                    :class="{ active: block.align === align }"
                                    :aria-pressed="block.align === align"
                                    :title="text('alinhar-' + align)"
                                    @click="block.align = align">
                                    <span class="certificate-issuer__align" :class="'certificate-issuer__align--' + align"><i></i><i></i><i></i></span>
                                </button>
                            </div>
                            <div v-if="block.type === 'text'" class="certificate-issuer__segmented certificate-issuer__segmented--icons" role="group" aria-label="<?= i::esc_attr__('Estilo') ?>">
                                <button type="button" :class="{ active: block.bold }" :aria-pressed="block.bold" title="<?= i::esc_attr__('Negrito') ?>" @click="block.bold = !block.bold"><b>B</b></button>
                                <button type="button" :class="{ active: block.italic }" :aria-pressed="block.italic" title="<?= i::esc_attr__('Itálico') ?>" @click="block.italic = !block.italic"><i>I</i></button>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset v-if="block.type === 'signature'">
                        <legend><?= i::__('Linha') ?></legend>
                        <div class="certificate-issuer__grid certificate-issuer__grid--2">
                            <label><?= i::__('Cor da linha') ?>
                                <span class="certificate-issuer__color">
                                    <input type="color" v-model="block.lineColor">
                                    <code>{{ block.lineColor }}</code>
                                </span>
                            </label>
                            <label><?= i::__('Espessura (pt, 0 sem linha)') ?><input type="number" min="0" max="5" step="0.25" v-bind="numberField('lineThickness')"></label>
                        </div>
                    </fieldset>

                    <fieldset v-if="block.type === 'text'">
                        <legend><?= i::__('Textos longos') ?></legend>
                        <mc-toggle v-model="block.fit" label="<?= i::esc_attr__('Reduzir a fonte quando o texto não couber') ?>"></mc-toggle>
                        <label v-if="block.fit" class="certificate-issuer__inline">
                            <?= i::__('Até') ?>
                            <input type="number" min="1" max="10" step="1" v-bind="numberField('maxLines')">
                            <?= i::__('linha(s)') ?>
                        </label>
                    </fieldset>
                </div>
            </aside>
        </div>
    </section>
</div>
