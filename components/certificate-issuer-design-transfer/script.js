app.component('certificate-issuer-design-transfer', {
    template: $TEMPLATES['certificate-issuer-design-transfer'],

    props: {
        entity: {
            type: Entity,
            required: true,
        },
        options: {
            type: Object,
            required: true,
        },
        dirty: {
            type: Boolean,
            default: false,
        },
    },

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('certificate-issuer-design-transfer');
        const messages = useMessages();

        return { text, messages };
    },

    data() {
        return {
            file: null,
            summary: null,
            checking: false,
            importing: false,
        };
    },

    computed: {
        // Há alterações não salvas no certificado ou em outros dados da oportunidade.
        unsaved() {
            return this.dirty || Object.keys(this.entity.data(true)).length > 0;
        },

        // O que o zip traz.
        contents() {
            if (!this.summary) {
                return '';
            }

            const values = {
                arquivo: this.file?.name,
                blocos: this.summary.blocks,
                imagens: this.summary.images,
                arte: this.text(this.summary.background ? 'sim' : 'nao'),
            };
            return this.text('conteudo', values);
        },

        // O que a importação apaga do design atual.
        removals() {
            if (!this.summary) {
                return '';
            }

            const total = this.summary.removedImages;
            const lines = [this.text('substituiDesign')];

            if (this.summary.replacesBackground) {
                lines.push(this.text('apagaArte'));
            }

            if (total) {
                lines.push(total === 1 ? this.text('apagaImagem') : this.text('apagaImagens', { total }));
            }

            return lines.join(' ');
        },
    },

    methods: {
        // Confere o zip escolhido e abre a confirmação com o que muda.
        async check(event) {
            const file = event.target.files?.[0];
            event.target.value = '';

            if (!file) {
                return;
            }

            this.checking = true;

            try {
                const summary = await this.send(this.options.checkUrl, file, 'erroConferir');

                if (summary) {
                    this.file = file;
                    this.summary = summary;
                    this.$refs.modal.open();
                }
            } finally {
                this.checking = false;
            }
        },

        // Substitui o design pelo do zip e recarrega a página com o design novo.
        async importDesign(modal) {
            this.importing = true;
            modal.loading(true);

            if (await this.send(this.options.importUrl, this.file, 'erroImportar')) {
                window.location.reload();
                return;
            }

            this.importing = false;
            modal.loading(false);
        },

        async send(url, file, error_text) {
            const body = new FormData();
            body.append('design', file);

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.messages.error(typeof data.error === 'string' ? data.error : this.text(error_text));
                    return null;
                }

                return data;
            } catch (error) {
                this.messages.error(this.text(error_text));
                return null;
            }
        },

        reset() {
            this.file = null;
            this.summary = null;
        },
    },
});
