<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-confirm-button
    mc-entities
    mc-icon
');
?>
<div class="certificate-issuer-access">
    <div class="certificate-issuer-access__filter">
        <label class="certificate-issuer-access__search">
            <mc-icon name="search"></mc-icon>
            <input type="search" v-model="keyword" placeholder="<?= i::esc_attr__('Nome ou número da oportunidade') ?>" aria-label="<?= i::esc_attr__('Buscar oportunidade') ?>">
        </label>
        <p class="certificate-issuer-access__hint"><?= i::__('A busca vale para as duas listas: oportunidades a liberar e oportunidades já liberadas.') ?></p>
    </div>

    <section class="certificate-issuer-access__section">
        <h2 class="certificate-issuer-access__title"><?= i::__('Liberar oportunidade') ?></h2>
        <p class="certificate-issuer-access__hint"><?= i::__('A liberação vale para a oportunidade e todas as suas fases.') ?></p>
        <p v-if="!searching" class="certificate-issuer-access__empty"><?= i::__('Use a busca acima para encontrar a oportunidade.') ?></p>

        <mc-entities v-if="searching" :key="term" type="opportunity" select="id,name,status,owner.{name}" :query="searchQuery" :limit="10" order="id DESC">
            <template #default="{ entities }">
                <ul class="certificate-issuer-access__list">
                    <li v-for="entity in entities" :key="entity.id" class="certificate-issuer-access__item">
                        <div class="certificate-issuer-access__info">
                            <strong>{{ entity.name }}</strong>
                            <span class="certificate-issuer-access__meta">
                                #{{ entity.id }}
                                <template v-if="entity.owner?.name"> · {{ entity.owner.name }}</template>
                                · {{ statusLabel(entity.status) }}
                            </span>
                        </div>
                        <span v-if="isAllowed(entity.id)" class="certificate-issuer-access__badge">
                            <mc-icon name="check"></mc-icon> <?= i::__('Liberada') ?>
                        </span>
                        <button v-else type="button" class="button button--primary button--sm" :disabled="saving === entity.id" @click="allow(entity)">
                            <?= i::__('Liberar') ?>
                        </button>
                    </li>
                </ul>
            </template>
            <template #empty>
                <p class="certificate-issuer-access__empty"><?= i::__('Nenhuma oportunidade encontrada.') ?></p>
            </template>
        </mc-entities>
    </section>

    <section class="certificate-issuer-access__section">
        <h2 class="certificate-issuer-access__title">
            <?= i::__('Oportunidades liberadas') ?>
            <span class="certificate-issuer-access__count">
                {{ term ? text('contagemFiltrada', { filtradas: filteredOpportunities.length, total: opportunities.length }) : opportunities.length }}
            </span>
        </h2>

        <p v-if="!opportunities.length" class="certificate-issuer-access__empty"><?= i::__('Nenhuma oportunidade liberada.') ?></p>
        <p v-else-if="!filteredOpportunities.length" class="certificate-issuer-access__empty"><?= i::__('Nenhuma oportunidade liberada encontrada.') ?></p>

        <ul v-else class="certificate-issuer-access__list">
            <li v-for="opportunity in visibleOpportunities" :key="opportunity.id" class="certificate-issuer-access__item">
                <div class="certificate-issuer-access__info">
                    <a :href="opportunity.editUrl"><strong>{{ opportunity.name }}</strong></a>
                    <span class="certificate-issuer-access__meta">
                        #{{ opportunity.id }}
                        <template v-if="opportunity.ownerName"> · {{ opportunity.ownerName }}</template>
                        · {{ statusLabel(opportunity.status) }}
                    </span>
                </div>
                <mc-confirm-button @confirm="revoke(opportunity)">
                    <template #button="{ open }">
                        <button type="button" class="button button--text-danger button--icon button--sm" :disabled="saving === opportunity.id" @click="open()">
                            <mc-icon name="trash"></mc-icon> <?= i::__('Remover acesso') ?>
                        </button>
                    </template>
                    <template #message>
                        <?= i::__('Remover o acesso? A aba Certificado some da oportunidade e os inscritos deixam de baixar o certificado. A configuração fica guardada.') ?>
                    </template>
                </mc-confirm-button>
            </li>
        </ul>

        <div v-if="visibleOpportunities.length < filteredOpportunities.length" class="load-more">
            <button type="button" class="button--large button button--primary-outline" @click="loadMoreAllowed()"><?= i::__('Carregar Mais') ?></button>
        </div>
    </section>
</div>
