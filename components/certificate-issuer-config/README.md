# Componente `<certificate-issuer-config>`

Editor do certificado na aba **Certificado** da edição da oportunidade. Aparece só para quem controla a oportunidade e só nas oportunidades liberadas no painel "Emissor de certificados".

- **Regras de emissão:** liga ou desliga a emissão, escolhe a fase que vale para ela e os status dessa fase que recebem o certificado.
- **Arte e página:** orientação, arte de fundo (grupo de arquivos `certificateIssuerBackground`) e padrão do nome do arquivo baixado.
- **Blocos:** texto, assinatura e imagem, posicionados sobre a prévia por arrasto ou pelos campos numéricos. Os textos aceitam `**negrito**`, `_itálico_` e os campos do formulário entre chaves (`{field_X}`, `{agente.nomeCompleto}`...).
- **Galeria:** imagens dos blocos de imagem e assinatura (grupo `certificateIssuerImages`).
- **Salvar certificado** grava a configuração no metadado `certificateIssuer` da oportunidade; o servidor normaliza o valor (`Services\Layout::normalize`).
- **Prévia em PDF** abre o PDF da configuração já salva, com valores de exemplo.

A tela é dividida em quatro componentes:

- `<certificate-issuer-config>`: regras, arte, galeria, lista de blocos e gravação. É o dono da configuração.
- [`<certificate-issuer-preview>`](../certificate-issuer-preview/README.md): a prévia, com arrastar e redimensionar.
- [`<certificate-issuer-block-form>`](../certificate-issuer-block-form/README.md): o formulário do bloco selecionado.
- [`<certificate-issuer-design-transfer>`](../certificate-issuer-design-transfer/README.md): exportação e importação do design.

Os dados vêm de `$MAPAS.config.certificateIssuer`, montado por `Services\EditorConfig`: campos disponíveis, placeholders fixos, fases com a situação da publicação, status, limite da galeria, fontes e seus arquivos, valores padrão, endereços da prévia, da exportação e da importação.

## Propriedades

- *Entity **entity***: a oportunidade em edição.

### Importando componente

```PHP
<?php $this->import('certificate-issuer-config'); ?>
```

### Usando o componente

```HTML
<certificate-issuer-config :entity="entity"></certificate-issuer-config>
```
