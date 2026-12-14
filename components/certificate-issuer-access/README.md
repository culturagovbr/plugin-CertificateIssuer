# Componente `<certificate-issuer-access>`

Liberação do certificado por oportunidade, na página "Emissor de certificados" do painel. Restrito ao saasSuperAdmin.

- Uma busca só vale para as duas listas: por nome ou pelo número da oportunidade, sem diferenciar acento nem maiúsculas.
- **Liberar oportunidade** lista as oportunidades encontradas (`<mc-entities>`, 10 por vez, com **Carregar Mais**) e libera pelo `POST certificate-issuer-access/allow`.
- **Oportunidades liberadas** mostra as liberadas, 10 por vez, e remove o acesso pelo `POST certificate-issuer-access/revoke`, com confirmação.
- Liberar uma fase libera a oportunidade principal. Remover o acesso esconde a aba Certificado e bloqueia prévia e downloads, mas guarda a configuração.

Os dados vêm de `$MAPAS.config.certificateIssuerAccess`: oportunidades liberadas e os endereços de liberar e revogar.

Não recebe propriedades.

### Importando componente

```PHP
<?php $this->import('certificate-issuer-access'); ?>
```

### Usando o componente

```HTML
<certificate-issuer-access></certificate-issuer-access>
```
