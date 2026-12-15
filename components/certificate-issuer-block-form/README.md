# Componente `<certificate-issuer-block-form>`

Formulário do bloco selecionado no editor do certificado (`<certificate-issuer-config>`): conteúdo, campos do formulário de inscrição, imagem, posição, fonte, cor, alinhamento e ajuste de textos longos. Altera direto o bloco recebido.

Usa `CertificateIssuerText`, definido em `<certificate-issuer-preview>`.

## Propriedades

- *Object **block***: bloco em edição.
- *String **title***: título do formulário.
- *Object **options***: dados de `$MAPAS.config.certificateIssuer` (fontes, campos e placeholders fixos).
- *Array **images***: imagens da galeria.
- *Boolean **galleryFull***: a galeria chegou ao limite.
- *Boolean **uploading***: há uma imagem em envio.

## Eventos

- **upload**: evento `change` do campo de arquivo, com a imagem escolhida.
- **toggle-ratio**: liga ou desliga a proporção da imagem.

### Importando componente

```PHP
<?php $this->import('certificate-issuer-block-form'); ?>
```

### Usando o componente

```HTML
<certificate-issuer-block-form :block="block" :title="title" :options="options" @upload="uploadImage"></certificate-issuer-block-form>
```
