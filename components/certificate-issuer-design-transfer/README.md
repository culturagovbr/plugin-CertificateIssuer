# Componente `<certificate-issuer-design-transfer>`

Exportação e importação do design do certificado no editor (`<certificate-issuer-config>`).

- **Exportar design** baixa o zip com os blocos, a orientação, o nome do arquivo, a arte de fundo e as imagens usadas pelos blocos.
- **Importar design** confere o zip no servidor e abre a confirmação com o que muda: blocos e imagens que chegam, a arte e as imagens atuais que serão apagadas e os campos do formulário que não existem na oportunidade. Ao confirmar, substitui o design e recarrega a página.
- Com alterações não salvas no certificado ou em outros dados da oportunidade, a importação fica desabilitada.

## Propriedades

- *Entity **entity***: a oportunidade em edição.
- *Object **options***: dados de `$MAPAS.config.certificateIssuer` (`exportUrl`, `checkUrl` e `importUrl`).
- *Boolean **dirty***: o editor tem alterações não salvas.

### Importando componente

```PHP
<?php $this->import('certificate-issuer-design-transfer'); ?>
```

### Usando o componente

```HTML
<certificate-issuer-design-transfer :entity="entity" :options="options" :dirty="dirty"></certificate-issuer-design-transfer>
```
