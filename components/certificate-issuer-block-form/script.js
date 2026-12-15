app.component('certificate-issuer-block-form', {
    template: $TEMPLATES['certificate-issuer-block-form'],

    emits: ['toggle-ratio', 'upload'],

    props: {
        block: {
            type: Object,
            required: true,
        },
        title: {
            type: String,
            required: true,
        },
        options: {
            type: Object,
            required: true,
        },
        images: {
            type: Array,
            default: () => [],
        },
        galleryFull: {
            type: Boolean,
            default: false,
        },
        uploading: {
            type: Boolean,
            default: false,
        },
    },

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('certificate-issuer-block-form');

        return { text };
    },

    data() {
        return {
            placeholder: '',
        };
    },

    computed: {
        fontGroups() {
            const labels = { sans: this.text('fontesSemSerifa'), serif: this.text('fontesComSerifa'), script: this.text('fontesManuscritas') };
            const groups = {};

            for (const font of this.options.fonts) {
                groups[font.group] = groups[font.group] || { label: labels[font.group] || font.group, fonts: [] };
                groups[font.group].fonts.push(font.name);
            }

            return Object.values(groups);
        },

        placeholders() {
            const fields = this.options.fields.map(field => ({
                key: field.key,
                label: `${field.title} (${field.phase})`,
            }));

            return [
                { group: this.text('dadosFixos'), items: this.options.fixedPlaceholders },
                { group: this.text('camposFormulario'), items: fields },
            ].filter(group => group.items.length);
        },
    },

    methods: {
        fontFamily(name) {
            return CertificateIssuerText.fontFamily(name);
        },

        // Campo numérico do bloco: aceita só números dentro dos limites e, ao sair, mostra o valor que vale.
        numberField(name) {
            const block = this.block;

            return {
                value: block[name],
                onInput: ({ target }) => {
                    if (target.value !== '' && !target.validity.rangeUnderflow && !target.validity.rangeOverflow) {
                        block[name] = Number(target.value);
                    }
                },
                onChange: ({ target }) => {
                    if (target.value !== '') {
                        block[name] = Math.min(Number(target.max), Math.max(Number(target.min), Number(target.value)));
                    }
                    target.value = block[name];
                },
            };
        },

        // Insere o placeholder escolhido na posição do cursor do campo de texto do bloco.
        insertPlaceholder() {
            if (!this.placeholder) {
                return;
            }

            const field = this.block.type === 'signature' ? 'name' : 'text';
            const token = `{${this.placeholder}}`;
            const input = this.$refs.blockText;
            const text = this.block[field] || '';

            if (input && typeof input.selectionStart === 'number') {
                const start = input.selectionStart;
                const end = input.selectionEnd;
                this.block[field] = text.slice(0, start) + token + text.slice(end);

                this.$nextTick(() => {
                    input.focus();
                    input.selectionStart = input.selectionEnd = start + token.length;
                });
            } else {
                this.block[field] = text + token;
            }

            this.placeholder = '';
        },
    },
});
