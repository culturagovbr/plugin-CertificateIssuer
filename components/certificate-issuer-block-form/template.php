<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-icon
    mc-toggle
');
?>
<div class="certificate-issuer__form" :key="block._uid">
    <h4>{{ title }}</h4>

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
                <input type="file" accept="image/png,image/jpeg" :aria-label="text('enviarImagem')" :disabled="uploading" @change="$emit('upload', $event)">
                <mc-icon :name="uploading ? 'loading' : 'upload'"></mc-icon>
            </label>
        </div>
        <label v-if="block.type === 'signature'" class="certificate-issuer__inline">
            <?= i::__('Altura da área da imagem') ?>
            <input type="number" min="3" max="60" step="1" v-bind="numberField('imageHeight')"> mm
        </label>
        <mc-toggle v-if="block.type === 'image'" :model-value="block.keepRatio" @update:model-value="$emit('toggle-ratio')" label="<?= i::esc_attr__('Manter proporção (desligado, a altura fica livre para esticar)') ?>"></mc-toggle>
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
                <select :value="block.fontFamily" @change="block.fontFamily = $event.target.value" :style="{ fontFamily: fontFamily(block.fontFamily) }">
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
