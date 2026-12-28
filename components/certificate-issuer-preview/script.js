// Itálico com `_texto_`, sem sublinhado colado a letras ou números.
const CERTIFICATE_ISSUER_ITALIC = /(^|[^\w])_(.+?)_(?!\w)/gs;

// Texto e fonte dos blocos na tela, para os componentes do editor do certificado.
globalThis.CertificateIssuerText = {
    escape(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    },

    // Mesmo HTML que o PDF gera para o texto do bloco.
    render(text, values) {
        let html = this.escape(text || '');
        html = html.replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>');
        html = html.replace(CERTIFICATE_ISSUER_ITALIC, '$1<em>$2</em>');
        html = html.replace(/\{([a-zA-Z0-9_.]+)\}/g, (match, key) => this.escape(values[key] ?? ''));

        return html.replace(/\r\n|\r|\n/g, '<br>');
    },

    // Texto sem marcação, com os valores dos campos.
    plain(text, values) {
        return (text || '')
            .replace(/\{([a-zA-Z0-9_.]+)\}/g, (match, key) => values[key] ?? '')
            .replace(/\*\*(.+?)\*\*/gs, '$1')
            .replace(CERTIFICATE_ISSUER_ITALIC, '$1$2');
    },

    // Nome da fonte na prévia, separado das fontes do tema.
    fontName(name) {
        return `CI ${name}`;
    },

    fontFamily(name) {
        return `'${this.fontName(name)}', '${name}', sans-serif`;
    },
};

app.component('certificate-issuer-preview', {
    template: $TEMPLATES['certificate-issuer-preview'],

    emits: ['select'],

    props: {
        blocks: {
            type: Array,
            required: true,
        },
        selected: {
            type: Number,
            default: null,
        },
        page: {
            type: Object,
            required: true,
        },
        background: {
            type: String,
            default: null,
        },
        images: {
            type: Array,
            default: () => [],
        },
        sampleValues: {
            type: Object,
            default: () => ({}),
        },
        fontFiles: {
            type: Array,
            default: () => [],
        },
    },

    data() {
        return {
            dragging: null,
            fontsVersion: 0,
        };
    },

    created() {
        // Mede a largura dos textos em fittedSize().
        this.measurer = document.createElement('canvas').getContext('2d');
        this.loadFonts();
    },

    watch: {
        usedFonts(current, previous) {
            current.filter(name => !previous.includes(name)).forEach(name => this.loadFont(name));
        },
    },

    computed: {
        usedFonts() {
            return [...new Set(this.blocks.map(block => block.fontFamily).filter(Boolean))];
        },
    },

    methods: {
        // Carrega as fontes do plugin no navegador e refaz a prévia quando chegam.
        loadFonts() {
            if (!window.FontFace || !document.fonts) {
                return;
            }

            for (const font of this.fontFiles) {
                document.fonts.add(new FontFace(CertificateIssuerText.fontName(font.name), `url("${font.url}")`, { weight: font.weight, style: font.style }));
            }

            this.usedFonts.forEach(name => this.loadFont(name));
        },

        loadFont(name) {
            if (!document.fonts) {
                return;
            }

            const variants = ['', 'bold ', 'italic ', 'italic bold '];
            Promise.all(variants.map(variant => document.fonts.load(`${variant}16px '${CertificateIssuerText.fontName(name)}'`).catch(() => null)))
                .then(() => this.fontsVersion++);
        },

        imageUrl(id) {
            return this.images.find(image => image.id === id)?.url || null;
        },

        renderText(text) {
            return CertificateIssuerText.render(text, this.sampleValues);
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

            const plain = CertificateIssuerText.plain(block.text, this.sampleValues);
            const widthPt = block.width / 100 * this.page.width * 72 / 25.4;
            const available = widthPt * block.maxLines * (block.maxLines > 1 ? 0.9 : 1);
            const style = `${block.italic ? 'italic ' : ''}${block.bold ? 'bold ' : ''}`;

            let size = block.fontSize;
            while (size > 6) {
                this.measurer.font = `${style}${size}px ${CertificateIssuerText.fontFamily(block.fontFamily)}`;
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
                fontFamily: CertificateIssuerText.fontFamily(block.fontFamily),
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

        // Altura do bloco na prévia, em % da página, ou null.
        heightOf(index) {
            const element = this.$refs.preview.querySelectorAll('.certificate-issuer__block')[index];
            const area = this.$refs.preview.getBoundingClientRect();

            return element && area.height ? Math.round(element.getBoundingClientRect().height / area.height * 1000) / 10 : null;
        },

        startDrag(event, index, mode = 'move') {
            this.$emit('select', index);

            const area = this.$refs.preview.getBoundingClientRect();
            const block = this.blocks[index];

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
            const block = this.blocks[index];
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

        stopDrag() {
            this.dragging = null;
            window.removeEventListener('pointermove', this.drag);
            window.removeEventListener('pointerup', this.stopDrag);
            window.removeEventListener('pointercancel', this.stopDrag);
        },
    },

    beforeUnmount() {
        this.stopDrag();
    },
});
