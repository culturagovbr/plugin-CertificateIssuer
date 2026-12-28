# Componente `<certificate-issuer-preview>`

Prévia do certificado no editor (`<certificate-issuer-config>`): mostra os blocos sobre a arte de fundo, na proporção da página, e permite arrastar e redimensionar.

- Altera a posição e o tamanho direto nos blocos recebidos.
- Carrega no navegador as fontes do plugin usadas pelos blocos.
- Usa as mesmas medidas do PDF (`Services\PdfRenderer`).

O script também define `CertificateIssuerText`, com a conversão dos textos e os nomes das fontes, usado pelos três componentes do editor.

## Propriedades

- *Array **blocks***: blocos do certificado.
- *Number **selected***: posição do bloco selecionado, ou `null`.
- *Object **page***: largura e altura da página em milímetros (`{ width, height }`).
- *String **background***: endereço da arte de fundo, ou `null`.
- *Array **images***: imagens da galeria.
- *Object **sampleValues***: valor de exemplo de cada campo, pela chave.
- *Array **fontFiles***: arquivos das fontes (`{ name, url, weight, style }`).

## Eventos

- **select**: posição do bloco clicado.

## Métodos

- **heightOf(index)**: altura do bloco na prévia, em % da página, ou `null`.

### Importando componente

```PHP
<?php $this->import('certificate-issuer-preview'); ?>
```

### Usando o componente

```HTML
<certificate-issuer-preview :blocks="certificate.blocks" :selected="selected" :page="page" @select="selected = $event"></certificate-issuer-preview>
```
