# Fontes do certificado

Fontes usadas no PDF e na prévia da tela, em TTF estático com o conjunto completo de caracteres. As de licença SIL vêm do Google Fonts.

| Família | Arquivos | Licença |
|---|---|---|
| Montserrat | `Montserrat-*.ttf` | SIL Open Font License 1.1 |
| Open Sans | `OpenSans-*.ttf` | SIL Open Font License 1.1 |
| Roboto | `Roboto-*.ttf` | SIL Open Font License 1.1 |
| Lato | `Lato-*.ttf` | SIL Open Font License 1.1 |
| Lora | `Lora-*.ttf` | SIL Open Font License 1.1 |
| Playfair Display | `PlayfairDisplay-*.ttf` | SIL Open Font License 1.1 |
| Great Vibes | `GreatVibes-Regular.ttf` | SIL Open Font License 1.1 |
| TeX Gyre Adventor | `TeXGyreAdventor-*.ttf` | GUST Font License (`GUST-FONT-LICENSE.txt`) |

Texto da licença SIL: https://openfontlicense.org/open-font-license-official-text/

A TeX Gyre Adventor vem do CTAN (`fonts/tex-gyre/opentype`), convertida de OpenType CFF para TrueType com o fontTools, sem mudar os desenhos nem as medidas.

Para incluir outra família, adicione os arquivos `Nome-Regular.ttf`, `Nome-Bold.ttf`, `Nome-Italic.ttf` e `Nome-BoldItalic.ttf` nesta pasta e registre a família em `Services/Layout.php` (`FONTS`). Variante ausente usa o arquivo `Regular`.
