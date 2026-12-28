app.component('certificate-issuer-access', {
    template: $TEMPLATES['certificate-issuer-access'],

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('certificate-issuer-access');
        const messages = useMessages();

        return { text, messages };
    },

    data() {
        const options = $MAPAS.config.certificateIssuerAccess;

        return {
            options,
            opportunities: options.opportunities,
            keyword: '',
            term: '',
            allowedLimit: 10,
            saving: null,
        };
    },

    watch: {
        // Aplica o termo digitado depois de uma pausa na digitação.
        keyword(value) {
            clearTimeout(this.termTimeout);
            this.termTimeout = setTimeout(() => {
                this.term = value.trim();
                this.allowedLimit = 10;
            }, 400);
        },
    },

    beforeUnmount() {
        clearTimeout(this.termTimeout);
    },

    computed: {
        allowedIds() {
            return this.opportunities.map((opportunity) => opportunity.id);
        },

        // Busca pelo número quando o termo só tem dígitos e por palavra-chave nos demais casos.
        searchQuery() {
            const keyword = this.term;
            const query = { parent: 'NULL()', status: 'GTE(-2)' };

            if (/^\d+$/.test(keyword)) {
                query.id = `EQ(${keyword})`;
            } else {
                query['@keyword'] = keyword;
            }

            return query;
        },

        searching() {
            return this.term.length > 0;
        },

        // Liberadas que casam com o termo: número exato ou parte do nome, sem diferença de acento e caixa.
        filteredOpportunities() {
            if (!this.term) {
                return this.opportunities;
            }

            if (/^\d+$/.test(this.term)) {
                return this.opportunities.filter((opportunity) => String(opportunity.id) === this.term);
            }

            const term = this.normalize(this.term);
            return this.opportunities.filter((opportunity) => this.normalize(opportunity.name).includes(term));
        },

        visibleOpportunities() {
            return this.filteredOpportunities.slice(0, this.allowedLimit);
        },
    },

    methods: {
        normalize(value) {
            return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        },

        loadMoreAllowed() {
            this.allowedLimit += 10;
        },

        statusLabel(status) {
            return this.text('status-' + status);
        },

        isAllowed(id) {
            return this.allowedIds.includes(id);
        },

        async allow(entity) {
            const summary = await this.send(this.options.allowUrl, entity.id);

            if (summary) {
                this.opportunities.unshift(summary);
                this.messages.success(this.text('liberada'));
            }
        },

        async revoke(opportunity) {
            const summary = await this.send(this.options.revokeUrl, opportunity.id);

            if (summary) {
                this.opportunities = this.opportunities.filter((item) => item.id !== opportunity.id);
                this.messages.success(this.text('revogada'));
            }
        },

        async send(url, id) {
            this.saving = id;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ opportunity: id }),
                });

                if (!response.ok) {
                    this.messages.error(this.text('erro'));
                    return null;
                }

                return await response.json();
            } catch (error) {
                this.messages.error(this.text('erro'));
                return null;
            } finally {
                this.saving = null;
            }
        },
    },
});
