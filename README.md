# CertificateIssuer

Certificado em PDF por inscrição, configurado em cada oportunidade do Mapas Culturais.

O `saasSuperAdmin` libera as oportunidades que usam o recurso, no painel **Emissor de certificados**. Nas oportunidades liberadas, o gestor habilita o certificado, envia a arte de fundo e compõe o certificado em blocos de texto, assinatura e imagem, usando os campos do formulário de inscrição. Cada inscrito baixa o próprio certificado pela página da inscrição.

## Ativação

Inclua o plugin na lista de `plugins` da configuração:

```php
return [
    'plugins' => [
        // ...
        'CertificateIssuer',
    ],
];
```

| Opção | Padrão | Descrição |
|---|---|---|
| `enabled` | `true` | Liga ou desliga o plugin na instalação; desligado, o painel, a aba e as rotas somem |

## Liberação por oportunidade

O recurso só aparece nas oportunidades liberadas. Quem libera é o `saasSuperAdmin`, no painel **Emissor de certificados** (`/painel/certificate-issuer`, menu Admin do painel), visível só para esse papel.

- **Busca**: no topo, pelo nome ou pelo número; filtra as duas listas.
- **Liberar oportunidade**: resultados da busca entre as oportunidades principais, 10 por vez, com **Carregar Mais**. A liberação vale para a oportunidade e todas as fases.
- **Oportunidades liberadas**: 10 por vez, com **Carregar Mais**, e **Remover acesso**, que pede confirmação. Com busca, o contador mostra quantas casam do total.

Sem liberação, a aba **Certificado** some da edição, a prévia e o download respondem 403 e a aba de download some da inscrição. Remover o acesso guarda a configuração (blocos, arte e imagens), que volta ao liberar de novo.

Só o `saasSuperAdmin` muda a liberação, também pela API: a tentativa de outro usuário de revogar é recusada, e a de liberar é descartada. A oportunidade duplicada nasce sem liberação.

## Configuração na oportunidade

Na edição de uma oportunidade liberada, aba **Certificado**, visível para quem controla a oportunidade:

- **Habilitar certificado**: liga o certificado só nesta oportunidade.
- **Fase que vale para a emissão**: a fase cujo resultado publicado libera o certificado. Padrão: a publicação final do resultado. A lista traz todas as fases, inclusive as de execução e de prestação de informações; os recursos não entram.
- **Status que dão direito**: status da inscrição **na fase escolhida** (Selecionada, Suplente, Não selecionada, Inválida, Pendente), com os nomes que a fase usa: na prestação de informações, por exemplo, Aprovado e Aprovado com ressalvas. Padrão: Selecionada.
- **Orientação**: A4 paisagem ou retrato.
- **Nome do arquivo**: aceita placeholders; padrão `certificado-{inscricao.numero}`.
- **Arte de fundo**: PNG ou JPG em página inteira, sem os textos variáveis. Envie em A4 a 300 dpi (3508 × 2480 px na paisagem); arte maior que isso é reduzida a 3508 px no maior lado no primeiro PDF, e a cópia é guardada como arquivo filho do original. A cópia reduzida de um PNG sai com canal alfa, o que deixa cada PDF várias vezes mais lento: para arte grande, prefira JPG.
- **Galeria de imagens**: até 20 imagens PNG ou JPG da oportunidade (logos, selos, assinaturas digitalizadas, elementos gráficos), usadas pelos blocos de imagem e de assinatura. Prefira PNG com fundo transparente.
- **Bloco de texto**: posição (esquerda e topo em % da página), largura (%), fonte, tamanho (pt), cor, alinhamento, altura da linha, negrito e itálico. A opção **Reduzir a fonte se o texto não couber** diminui o tamanho até o texto caber no número máximo de linhas.
- **Bloco de assinatura**: imagem da assinatura (opcional), linha, nome em negrito e cargo (Enter quebra a linha). Ajustam-se posição, largura, fonte, tamanho, cor, alinhamento, cor e espessura da linha e altura da área da imagem. A área da imagem tem altura fixa, então a linha fica no mesmo lugar com ou sem imagem. Nome e cargo aceitam placeholders.
- **Bloco de imagem**: uma imagem da galeria, com largura e opacidade. Com **Manter proporção** ligado, a altura acompanha a largura; desligado, a altura é livre (% da página) e a imagem pode ser esticada.
- **Fontes**: Montserrat, Open Sans, Roboto, Lato, Lora, Playfair Display e Great Vibes (pack do plugin, licença OFL, em `assets/fonts`), além de DejaVu Sans, DejaVu Serif, Helvetica e Times do dompdf. A prévia da tela usa os mesmos arquivos do PDF. Para incluir outra família, veja `assets/fonts/LICENSES.md`.

A prévia ao vivo mostra os títulos dos campos no lugar dos valores. Os blocos são movidos arrastando e redimensionados pela alça no canto inferior direito do bloco selecionado. O botão **Prévia em PDF** gera o PDF da configuração já salva. As alterações da aba só são gravadas pelo botão **Salvar certificado**; o **Salvar** geral da oportunidade não as leva.

### Marcação do texto

| Marcação | Resultado |
|---|---|
| `**texto**` | negrito |
| `_texto_` | itálico |
| Enter | quebra de linha |
| `{chave}` | valor do placeholder |

### Placeholders

Campos do formulário, de qualquer fase da oportunidade: `{field_<id>}`. A tela lista os campos pelo título. CPF e CNPJ saem com máscara, datas como `dd/mm/aaaa` e listas separadas por vírgula. Campos de arquivo, seção, pessoas, links, endereços e espaço não entram.

| Placeholder | Valor |
|---|---|
| `{inscricao.numero}` | Número da inscrição |
| `{inscricao.categoria}` | Categoria |
| `{inscricao.faixa}` | Faixa |
| `{inscricao.tipoProponente}` | Tipo de proponente |
| `{agente.nome}` | Nome do agente responsável |
| `{agente.nomeCompleto}` | Nome completo do agente responsável |
| `{agente.documento}` | CPF/CNPJ do agente responsável |
| `{oportunidade.nome}` | Nome da oportunidade |
| `{data.emissao}` | Data do download, `dd/mm/aaaa` |
| `{data.extenso}` | Data do download por extenso |

## Exportar e importar o design

No topo da aba **Certificado**, **Exportar design** baixa um zip para levar o design a outra oportunidade.

- **O zip leva:** a orientação, o nome do arquivo baixado, os blocos, a arte de fundo e as imagens da galeria usadas pelos blocos, nos arquivos originais. Os blocos citam as imagens pelo nome dentro do zip.
- **O zip não leva:** as regras de emissão (certificado habilitado, fase e status), nem as imagens da galeria que nenhum bloco usa.
- **Importar design** confere o zip no servidor e mostra, antes de gravar, o que chega e o que será apagado. Ao confirmar, o design, a arte de fundo e toda a galeria da oportunidade são substituídos pelos do zip, e a arte e as imagens antigas são apagadas. **Não há como desfazer.** As regras de emissão da oportunidade não mudam.
- **Campos do formulário:** `{field_X}` é de cada oportunidade. A confirmação lista os campos que não existem na oportunidade de destino; eles saem em branco no PDF até serem trocados no editor. Os placeholders fixos (`{agente.nomeCompleto}`, `{inscricao.numero}`...) servem em qualquer oportunidade.
- Com alterações não salvas no editor ou em outros dados da oportunidade, a importação fica desabilitada.
- Exportar e importar exigem o mesmo acesso de configurar o certificado.

O zip aceito tem só `design.json`, `fundo.png|jpg` e `imagens/NN.png|jpg`, até 30 blocos e 20 imagens, cada imagem usada por um bloco e conferida como PNG ou JPG; qualquer outro arquivo ou caminho recusa o zip inteiro. Se a importação falhar antes de gravar o design, as imagens novas são apagadas e o design anterior fica como estava.

## Regras de emissão

A inscrição tem certificado quando:

1. a oportunidade está liberada no painel, e o certificado está habilitado nela e tem ao menos um bloco;
2. o resultado da fase que vale para a emissão está publicado;
3. a inscrição de mesmo número, nessa fase, está num dos status configurados. Na fase de execução, em que a inscrição pode ter vários pedidos, basta um deles.

Se a fase escolhida for excluída, nenhum inscrito baixa até o gestor escolher outra.

Baixam o certificado:

- quem controla a inscrição (o agente responsável e quem tem controle sobre ele), quando as regras acima valem;
- quem controla a oportunidade, a qualquer momento, para conferência.

Avaliadores não baixam. A aba **Certificado** da inscrição só aparece para quem pode baixar.

## Rotas

| Rota | Acesso | Resposta |
|---|---|---|
| `GET /certificate-issuer/download/{inscrição}` | Regras acima | PDF da inscrição |
| `GET /certificate-issuer/preview/{oportunidade}` | Quem controla a oportunidade liberada | PDF com valores de exemplo |
| `GET /certificate-issuer-design/export/{oportunidade}` | Quem controla a oportunidade liberada | Zip com o design |
| `POST /certificate-issuer-design/check/{oportunidade}` (arquivo `design`) | Quem controla a oportunidade liberada | Resumo do que a importação muda, sem gravar |
| `POST /certificate-issuer-design/import/{oportunidade}` (arquivo `design`) | Quem controla a oportunidade liberada | Substitui o design pelo do zip |
| `POST /certificate-issuer-access/allow` (`opportunity`) | `saasSuperAdmin` | Libera a oportunidade; responde com os dados dela |
| `POST /certificate-issuer-access/revoke` (`opportunity`) | `saasSuperAdmin` | Remove a liberação; responde com os dados dela |
| `GET /painel/certificate-issuer` | `saasSuperAdmin` | Painel **Emissor de certificados** |

## Dados

- Metadado da oportunidade `certificateIssuer` (JSON, privado): a configuração, saneada ao gravar.
- Metadado da oportunidade `certificateIssuerAllowed` (privado, `1` ou vazio): a liberação dada no painel.
- Grupo de arquivo da oportunidade `certificateIssuerBackground` (privado): a arte de fundo.
- Grupo de arquivo da oportunidade `certificateIssuerImages` (privado): a galeria de imagens dos blocos. Os dois grupos continuam privados quando a oportunidade é publicada, e só quem controla a oportunidade vê os arquivos.
- Transformações de imagem do core `certificateIssuerBackground` (3508 px) e `certificateIssuerImage` (2000 px): cópias reduzidas das imagens grandes, nos grupos `img:*`, com a mesma privacidade do original e apagadas junto com ele.
- `PRIVATE_FILES_PATH/certificate-issuer/fonts`: cache das fontes processadas pelo dompdf.

Não cria tabelas nem altera o banco.

## Testes

A partir de `tests/` do repositório principal, com o plugin em `src/plugins/CertificateIssuer`:

```bash
docker compose -f docker-compose.yml -f ../src/plugins/CertificateIssuer/tests/docker-compose.yml \
  run --rm mapas pu /var/www/tests/CertificateIssuer
```

Em máquinas ARM, prefixe com `DOCKER_DEFAULT_PLATFORM=linux/amd64`.
