let certificateIssuerBlockId = 0;

app.component('certificate-issuer-config', {
    template: $TEMPLATES['certificate-issuer-config'],

    props: {
        entity: {
            type: Entity,
            required: true,
        },
    },

    setup() {
        // os textos estão localizados no arquivo texts.php deste componente
        const text = Utils.getTexts('certificate-issuer-config');
        const messages = useMessages();

        return { text, messages };
    },

    data() {
        const options = $MAPAS.config.certificateIssuer;
        const certificate = this.load(this.entity[options.metadata], options);

        return {
            options,
            certificate,
            savedSnapshot: this.snapshot(certificate),
            selected: certificate.blocks.length ? 0 : null,
            saving: false,
            uploading: false,
        };
    },

    mounted() {
        window.addEventListener('beforeunload', this.confirmExit);
    },

    watch: {
        // Tira dos blocos as imagens que saíram da galeria.
        imageIds(current, previous) {
            const removed = previous.filter(id => !current.includes(id));
            let used = false;

            for (const block of this.certificate.blocks) {
                if (removed.includes(block.fileId)) {
                    block.fileId = null;
                    used = true;
                }
            }

            if (used) {
                this.messages.warning(this.text('imagemRemovidaDosBlocos'));
            }
        },
    },

    computed: {
        block() {
            return this.selected === null ? null : this.certificate.blocks[this.selected] || null;
        },

        dirty() {
            return this.snapshot(this.certificate) !== this.savedSnapshot;
        },

        // Emissão ligada sem nenhum status que dê direito ao certificado.
        missingStatus() {
            return this.certificate.enabled && !this.certificate.statuses.length;
        },

        // Fase escolhida para a emissão; indefinida quando ela saiu da oportunidade.
        issuingPhase() {
            return this.options.phases.find(phase => phase.value === this.certificate.phase);
        },

        // Status com os nomes da fase escolhida.
        statuses() {
            return (this.issuingPhase || this.options).statuses;
        },

        // Emissão ligada com uma fase que não é da oportunidade.
        missingPhase() {
            return this.certificate.enabled && !this.issuingPhase;
        },

        page() {
            return this.certificate.orientation === 'portrait' ? { width: 210, height: 297 } : { width: 297, height: 210 };
        },

        background() {
            const file = this.entity.files?.[this.options.fileGroup];
            return file?.url || null;
        },

        images() {
            const files = this.entity.files?.[this.options.imagesGroup];
            if (!files) {
                return [];
            }
            return Array.isArray(files) ? files : [files];
        },

        imageIds() {
            return this.images.map(image => image.id);
        },

        galleryFull() {
            return this.images.length >= this.options.maxImages;
        },

        sampleValues() {
            const values = {};

            for (const field of this.options.fields) {
                values[field.key] = `[${field.title}]`;
            }

            for (const item of this.options.fixedPlaceholders) {
                values[item.key] = `[${item.label}]`;
            }

            return values;
        },
    },

    methods: {
        // Pede confirmação ao sair da página com o certificado não salvo.
        confirmExit(event) {
            if (this.dirty) {
                event.preventDefault();
                event.returnValue = true;
            }
        },

        // Configuração completa, com uma chave de tela em cada bloco.
        load(saved, options) {
            const current = Object.assign(JSON.parse(JSON.stringify(options.defaults)), JSON.parse(JSON.stringify(saved || {})));
            current.statuses = Array.isArray(current.statuses) ? current.statuses : [];
            current.blocks = (Array.isArray(current.blocks) ? current.blocks : []).map(block => {
                const type = options.blockDefaults[block.type] ? block.type : 'text';
                return this.withUid(Object.assign({}, options.blockDefaults[type], block, { type }));
            });

            return current;
        },

        withUid(block) {
            block._uid = ++certificateIssuerBlockId;
            return block;
        },

        // Configuração sem as chaves de tela, como é gravada.
        serialize(certificate) {
            return Object.assign({}, certificate, {
                blocks: certificate.blocks.map(({ _uid, ...block }) => block),
            });
        },

        snapshot(certificate) {
            return JSON.stringify(this.serialize(certificate));
        },

        addBlock(type) {
            const defaults = this.options.blockDefaults[type];
            const block = Object.assign({}, defaults);
            const same = this.certificate.blocks.filter(item => item.type === type);
            const last = same[same.length - 1];

            if (type === 'text') {
                block.text = this.text('novoBloco');
                block.y = last ? Math.min(90, last.y + 10) : defaults.y;
            }

            if (type === 'signature') {
                block.name = this.text('nomeAssinatura');
                block.role = this.text('cargoAssinatura');
                if (last) {
                    block.x = Math.min(100 - block.width, last.x + last.width + 5);
                    block.y = last.y;
                }
            }

            if (type === 'image' && this.images.length) {
                block.fileId = this.images[this.images.length - 1].id;
            }

            this.certificate.blocks.push(this.withUid(block));
            this.selected = this.certificate.blocks.length - 1;
        },

        duplicateBlock(index) {
            const copy = this.withUid(Object.assign({}, this.certificate.blocks[index]));
            copy.y = Math.min(100, copy.y + 5);
            this.certificate.blocks.splice(index + 1, 0, copy);
            this.selected = index + 1;
        },

        removeBlock(index) {
            this.certificate.blocks.splice(index, 1);
            this.selected = this.certificate.blocks.length ? Math.min(index, this.certificate.blocks.length - 1) : null;
        },

        moveBlock(index, offset) {
            const target = index + offset;

            if (target < 0 || target >= this.certificate.blocks.length) {
                return;
            }

            const blocks = this.certificate.blocks;
            [blocks[index], blocks[target]] = [blocks[target], blocks[index]];
            this.selected = target;
        },

        blockTypeLabel(block) {
            return this.text('tipo-' + block.type);
        },

        blockLabel(block) {
            if (block.type === 'signature') {
                return CertificateIssuerText.plain(block.name, this.sampleValues).trim() || this.text('assinaturaSemNome');
            }

            if (block.type === 'image') {
                const image = this.imageById(block.fileId);
                return image ? (image.description || image.name) : this.text('imagemNaoEscolhida');
            }

            const resume = CertificateIssuerText.plain(block.text, this.sampleValues).replace(/\s+/g, ' ').trim();
            return resume || this.text('blocoVazio');
        },

        imageById(id) {
            return this.images.find(image => image.id === id) || null;
        },

        // Envia uma imagem para a galeria; com um bloco de imagem ou assinatura selecionado, já a aplica nele.
        async uploadImage(event) {
            const file = event.target.files?.[0];
            event.target.value = '';

            if (!file) {
                return;
            }

            this.uploading = true;

            try {
                const uploaded = await this.entity.upload(file, { group: this.options.imagesGroup, description: file.name });
                if (uploaded?.id && this.block && (this.block.type === 'image' || this.block.type === 'signature')) {
                    this.block.fileId = uploaded.id;
                }
            } catch (error) {
                // A entidade exibe a mensagem de erro.
            } finally {
                this.uploading = false;
            }
        },

        // Ao liberar a altura, parte da altura atual da imagem na prévia.
        toggleKeepRatio() {
            if (this.block.keepRatio) {
                this.block.height = this.$refs.preview.heightOf(this.selected) ?? this.block.height;
            }

            this.block.keepRatio = !this.block.keepRatio;
        },

        toggleStatus(value) {
            const statuses = this.certificate.statuses;
            const index = statuses.indexOf(value);

            if (index === -1) {
                statuses.push(value);
            } else {
                statuses.splice(index, 1);
            }
        },

        async save() {
            this.saving = true;
            this.entity[this.options.metadata] = this.serialize(JSON.parse(JSON.stringify(this.certificate)));

            try {
                await this.entity.save();
                this.savedSnapshot = this.snapshot(this.certificate);
            } catch (error) {
                // A entidade exibe a mensagem de erro.
            } finally {
                this.saving = false;
            }
        },
    },

    beforeUnmount() {
        window.removeEventListener('beforeunload', this.confirmExit);
    },
});
