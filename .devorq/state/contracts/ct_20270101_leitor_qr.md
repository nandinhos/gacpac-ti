# CONTRATO DE IMPLEMENTAÇÃO - Leitor de QR

> Vale para todas as sessões do loop. Este contrato já cumpre o /scope-guard: não gere outro e não faça perguntas.
> O loop faz a verificação e o commit: /pre-flight, /quality-gate, /session-audit e checkpoints do DEVORQ estão dispensados, e nada novo é gravado em `.devorq/`.
> Fases: `.loop-enginner/PHASES-leitor-qr.md`.

## IDENTIFICAÇÃO
- **Tipo**: fix · **Complexidade**: média · **Branch**: `fix/leitor-qr`, a partir da `dev` em `69961fad`
- **Execução**: loop-enginner, 1 fase, 1 commit, 4 gates, só ao comando do responsável

## O PROBLEMA
O leitor do inventário recusa sempre os mesmos códigos: 13 de 901 medidos. A etiqueta está certa. O localizador de cantos do `html5-qrcode` 2.3.9 confunde um trecho do desenho com um canto e desiste. Girar a imagem alguns graus muda a escolha e a leitura passa.

## FAZER
1. Leitura por imagem: tentar de novo com giros quando a original falhar
2. Câmera: a mesma releitura, com a etiqueta parada
3. Cenário de navegador com os 13 códigos, por imagem e pela câmera

## NÃO FAZER
1. Biblioteca nova, troca de versão, mudança em `vendor/` ou `node_modules/`, ou migration
2. Mudança em `AssetLabelService`, no conteúdo ou no desenho do QR: as etiquetas já impressas continuam valendo
3. Redesenho da tela, texto novo ou refatoração que a fase não cita
4. Mudança em regra de negócio: `.devorq/state/contracts/ct_20261226_ciclo4.md`, seção REGRAS DE NEGÓCIO

## COMO TRABALHAR
- Teste que falha antes da correção, com a falha vista na sessão.
- Textos em português, com acentuação correta. Comentário só onde o motivo não é óbvio.
- Se mudar PHP, antes de terminar rode `docker compose exec -T laravel.test vendor/bin/pint --dirty`.
- **Validação da sessão**: só o comando rápido abaixo. A validação completa é do loop, logo depois da sessão: não a rode.
- O que você não conferiu executando, declare como não verificado. Celular real fica com o responsável.

## COMANDO RÁPIDO
```
docker compose exec -T laravel.test npm run build
VISUAL_SO=1 VISUAL_FILTRO='camera|etiqueta|leitor' bash .loop-enginner/visual/gate2.sh
```
O build é necessário antes do cenário quando muda CSS, JavaScript ou classe em Blade.

## PROIBIDO ÀS SESSÕES
- Criar commit, trocar de branch, mexer em stash ou histórico
- Tocar em `.env`, `Dockerfile`, `docker-compose.yml`, `docker/`, `.devorq/`, `.loop-enginner/`, `ROADMAP.md` e `docs/BACKLOG.md`
- Gravar, migrar ou limpar o banco `gacpac_ti`. Prova é no banco `testing` ou no `visual`
- `migrate:fresh`, `migrate:refresh`, `db:wipe`, `docker compose down`, `up`, `build`, `restart` ou `prune`
- **Exceção**: rodar o comando rápido, que cuida do próprio contêiner, banco e arquivos

## TESTES
- Nenhum teste ou cenário é pulado, removido ou enfraquecido, nem ganha tempo de espera maior para passar.
- `tests/visual/camera.mjs` e `tests/visual/etiqueta.mjs` não são alterados.

## CONCLUÍDO QUANDO
- [ ] A fase tem commit e os 4 gates verdes
- [ ] Relatório e caixa-preta conferidos, e os 901 códigos medidos de novo com o código novo
- [ ] O responsável leu uma etiqueta impressa com um celular real (a câmera exige endereço HTTPS)

## COMO INICIAR (fora do loop, ao comando do responsável)
```
bash .loop-enginner/visual/prontidao.sh .loop-enginner/PHASES-leitor-qr.md
loop-enginner run .loop-enginner/PHASES-leitor-qr.md
```
A aplicação da porta 8900 usa o mesmo código que o loop altera: não usar o sistema durante o run. Não há migration.
