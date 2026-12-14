// Itálico com `_texto_`, sem sublinhado colado a letras ou números.
const CERTIFICATE_ISSUER_ITALIC = /(^|[^\w])_(.+?)_(?!\w)/gs;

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
            placeholder: '',
            saving: false,
            uploading: false,
            dragging: null,
            fontsVersion: 0,
        };
    },

    created() {
        this.loadFonts();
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

        // Carrega as fontes do plugin no navegador e refaz a prévia quando chegam.
        loadFonts() {
            if (!window.FontFace || !document.fonts) {
                return;
            }

            for (const font of this.options.fontFiles || []) {
                document.fonts.add(new FontFace(this.previewFont(font.name), `url("${font.url}")`, { weight: font.weight, style: font.style }));
            }

            const used = new Set(this.certificate.blocks.map(block => block.fontFamily).filter(Boolean));
            used.forEach(name => this.loadFont(name));
        },

        loadFont(name) {
            if (!document.fonts || !name) {
                return;
            }

            const variants = ['', 'bold ', 'italic ', 'italic bold '];
            Promise.all(variants.map(variant => document.fonts.load(`${variant}16px '${this.previewFont(name)}'`).catch(() => null)))
                .then(() => this.fontsVersion++);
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
            this.loadFont(block.fontFamily);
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
                return this.plainText(block.name).trim() || this.text('assinaturaSemNome');
            }

            if (block.type === 'image') {
                const image = this.imageById(block.fileId);
                return image ? (image.description || image.name) : this.text('imagemNaoEscolhida');
            }

            const resume = this.plainText(block.text).replace(/\s+/g, ' ').trim();
            return resume || this.text('blocoVazio');
        },

        // Nome da fonte na prévia, separado das fontes do tema.
        previewFont(name) {
            return `CI ${name}`;
        },

        cssFont(name) {
            return `'${this.previewFont(name)}', '${name}', sans-serif`;
        },

        changeFont(name) {
            this.block.fontFamily = name;
            this.loadFont(name);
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

        imageById(id) {
            return this.images.find(image => image.id === id) || null;
        },

        imageUrl(id) {
            return this.imageById(id)?.url || null;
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

        // Insere o placeholder escolhido na posição do cursor do campo de texto do bloco.
        insertPlaceholder() {
            if (!this.placeholder || !this.block) {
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

        escape(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },

        // Mesmo HTML que o PDF gera para o texto do bloco.
        renderText(text) {
            let html = this.escape(text || '');
            html = html.replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>');
            html = html.replace(CERTIFICATE_ISSUER_ITALIC, '$1<em>$2</em>');
            html = html.replace(/\{([a-zA-Z0-9_.]+)\}/g, (match, key) => this.escape(this.sampleValues[key] ?? ''));

            return html.replace(/\r\n|\r|\n/g, '<br>');
        },

        plainText(text) {
            return (text || '')
                .replace(/\{([a-zA-Z0-9_.]+)\}/g, (match, key) => this.sampleValues[key] ?? '')
                .replace(/\*\*(.+?)\*\*/gs, '$1')
                .replace(CERTIFICATE_ISSUER_ITALIC, '$1$2');
        },

        // Mesmo cálculo do PDF: reduz a fonte até o texto caber no número de linhas.
        fittedSize(block) {
            if (block.type !== 'text' || !block.fit) {
                return block.fontSize;
            }

            // Refaz a medida quando as fontes terminam de carregar.
            if (this.fontsVersion < 0) {
                return block.fontSize;
            }

            this.measurer = this.measurer || document.createElement('canvas').getContext('2d');

            const plain = this.plainText(block.text);
            const widthPt = block.width / 100 * this.page.width * 72 / 25.4;
            const available = widthPt * block.maxLines * (block.maxLines > 1 ? 0.9 : 1);
            const style = `${block.italic ? 'italic ' : ''}${block.bold ? 'bold ' : ''}`;

            let size = block.fontSize;
            while (size > 6) {
                this.measurer.font = `${style}${size}px ${this.cssFont(block.fontFamily)}`;
                if (this.measurer.measureText(plain).width <= available) {
                    break;
                }
                size = Math.round((size - 0.5) * 100) / 100;
            }

            return Math.max(size, 6);
        },

        // Medida em milímetros na escala da prévia.
        mm(value) {
            return `${(value / this.page.width) * 100}cqw`;
        },

        pt(value) {
            return this.mm(value * 0.3528);
        },

        blockStyle(block) {
            const style = {
                left: `${block.x}%`,
                top: `${block.y}%`,
                width: `${block.width}%`,
            };

            if (block.type === 'image') {
                style.opacity = block.opacity;
                if (!block.keepRatio) {
                    style.height = `${block.height}%`;
                }
                return style;
            }

            Object.assign(style, {
                fontFamily: this.cssFont(block.fontFamily),
                fontSize: this.pt(this.fittedSize(block)),
                color: block.color,
                textAlign: block.align,
            });

            if (block.type === 'signature') {
                style.lineHeight = 1.2;
                return style;
            }

            return Object.assign(style, {
                lineHeight: block.lineHeight,
                fontWeight: block.bold ? 'bold' : 'normal',
                fontStyle: block.italic ? 'italic' : 'normal',
            });
        },

        signatureAreaStyle(block) {
            return { height: this.mm(Math.max(0, block.imageHeight - 2)) };
        },

        signatureImageStyle(block) {
            return { height: this.mm(block.imageHeight) };
        },

        signatureLineStyle(block) {
            return {
                borderTop: block.lineThickness > 0 ? `${this.pt(block.lineThickness)} solid ${block.lineColor}` : 'none',
                paddingTop: this.mm(1.5),
            };
        },

        startDrag(event, index, mode = 'move') {
            this.selected = index;

            const area = this.$refs.preview.getBoundingClientRect();
            const block = this.certificate.blocks[index];

            this.dragging = {
                mode,
                index,
                area,
                startX: event.clientX,
                startY: event.clientY,
                x: block.x,
                y: block.y,
                width: block.width,
                height: block.height,
            };

            window.addEventListener('pointermove', this.drag);
            window.addEventListener('pointerup', this.stopDrag);
            window.addEventListener('pointercancel', this.stopDrag);
        },

        drag(event) {
            if (!this.dragging) {
                return;
            }

            const { mode, index, area, startX, startY, x, y, width, height } = this.dragging;
            const block = this.certificate.blocks[index];
            const round = (value, min = 0) => Math.round(Math.max(min, Math.min(100, value)) * 10) / 10;
            const dx = (event.clientX - startX) / area.width * 100;
            const dy = (event.clientY - startY) / area.height * 100;

            if (mode === 'resize') {
                block.width = round(width + dx, 1);
                if (block.type === 'image' && !block.keepRatio) {
                    block.height = round(height + dy, 1);
                }
                return;
            }

            block.x = round(x + dx);
            block.y = round(y + dy);
        },

        // Ao liberar a altura, parte da altura atual da imagem na prévia.
        toggleKeepRatio() {
            const block = this.block;

            if (block.keepRatio) {
                const element = this.$refs.preview.querySelectorAll('.certificate-issuer__block')[this.selected];
                const area = this.$refs.preview.getBoundingClientRect();
                if (element && area.height) {
                    block.height = Math.round(element.getBoundingClientRect().height / area.height * 1000) / 10;
                }
            }

            block.keepRatio = !block.keepRatio;
        },

        stopDrag() {
            this.dragging = null;
            window.removeEventListener('pointermove', this.drag);
            window.removeEventListener('pointerup', this.stopDrag);
            window.removeEventListener('pointercancel', this.stopDrag);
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
        this.stopDrag();
        window.removeEventListener('beforeunload', this.confirmExit);
    },
});
