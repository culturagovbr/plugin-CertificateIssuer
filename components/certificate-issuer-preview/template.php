<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-icon
');
?>
<div class="certificate-issuer__canvas">
    <div ref="preview"
        class="certificate-issuer__preview"
        :class="{ 'certificate-issuer__preview--empty': !background }"
        :style="{ aspectRatio: page.width + ' / ' + page.height }">
        <img v-if="background" :src="background" class="certificate-issuer__background" alt="">
        <span v-else class="certificate-issuer__preview-hint"><?= i::__('Envie a arte de fundo para ver o certificado completo') ?></span>
        <div v-for="(item, index) in blocks"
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
