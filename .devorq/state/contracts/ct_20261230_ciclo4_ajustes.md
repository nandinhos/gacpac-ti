# CONTRATO DE IMPLEMENTAÇÃO - Ajustes do ciclo 4

> Vale para todas as sessões do loop. Este contrato já cumpre o /scope-guard: não gere outro e não faça perguntas.
> O loop faz a verificação e o commit: /pre-flight, /quality-gate, /session-audit e checkpoints do DEVORQ estão dispensados, e nada novo é gravado em `.devorq/`.
> Fases: `.loop-enginner/PHASES-ciclo4-ajustes.md`.

## IDENTIFICAÇÃO
- **Tipo**: fix + limpeza · **Complexidade**: média · **Branch**: `feature/ciclo-4-ajustes`, a partir da `feature/ciclo-4` em `b37d33e8`
- **Execução**: loop-enginner, 1 sessão nova e 1 commit por fase, 4 gates, só ao comando do responsável

## O PROBLEMA
O ciclo 4 terminou com sobras, achadas depois pela auditoria: foco que às vezes não entra no modal, erro que não fica ligado ao campo, foco cortado, telas de impressão sem atalho para o conteúdo, ações sem prova de andamento, uma tela sem rota e o ROADMAP atrasado.

## FAZER
1. Teclado e foco (fase 1)
2. Formulários: erro ligado ao campo e asterisco legível (fase 2)
3. Andamento, remoção da tela `photos/index` e documentos (fase 3)

## NÃO FAZER
1. Função nova, redesenho, modo escuro, pacote novo ou migration
2. Refatoração que a fase não cita
3. Mudar regra de negócio. As do ciclo 4 continuam valendo: `.devorq/state/contracts/ct_20261226_ciclo4.md`, seção REGRAS DE NEGÓCIO

## COMO TRABALHAR
- Cada task traz a lista fechada dos casos. Corrija todos; caso fora da lista não entra: declare no fim como observação.
- Teste que falha antes da correção. Se o caso já funciona, não mude o código: deixe só o teste que prova.
- Reutilize o que existe (`x-ui.*`, `resources/js/acessibilidade.js`, `resources/js/carregamento.js`). Antes de mudar algo compartilhado, busque quem usa.
- Textos em português, com acentuação correta. Cor `fab-blue`, sem `dark:` e sem `indigo-`.
- Antes de terminar, rode `docker compose exec -T laravel.test vendor/bin/pint --dirty`.
- **Validação da sessão**: só os testes e cenários ligados à mudança, com o comando rápido abaixo. A validação completa é do loop, logo depois da sessão: não a rode.
- O que você não conferiu executando, declare como não verificado.

## COMANDO RÁPIDO
```
docker compose exec -T laravel.test php artisan test --filter=NomeDoTeste
docker compose exec -T laravel.test npm run build
VISUAL_SO=1 VISUAL_FILTRO='nome-do-cenario' bash .loop-enginner/visual/gate2.sh
```
O build é necessário antes do cenário quando muda CSS, JavaScript ou classe em Blade. O filtro é o nome do arquivo em `tests/visual/`.

## PROIBIDO ÀS SESSÕES
- Criar commit, trocar de branch, mexer em stash ou histórico
- Tocar em `.env`, `Dockerfile`, `docker-compose.yml`, `docker/`, `.devorq/` e `.loop-enginner/` (inclusive `.loop-enginner/visual/`)
- Tocar em `ROADMAP.md` e `docs/BACKLOG.md` fora da fase 3
- Gravar, migrar ou limpar o banco `gacpac_ti`. Prova é no banco `testing` ou no `visual`
- `migrate:fresh`, `migrate:refresh`, `db:wipe`, `docker compose down`, `up`, `build`, `restart` ou `prune`
- **Exceção**: rodar o comando rápido, que cuida do próprio contêiner, banco e arquivos

## TESTES
- Nenhum teste ou cenário é pulado, removido ou enfraquecido, nem ganha tempo de espera maior para passar.
- Únicos ajustes autorizados, na fase 3, por causa da remoção de `photos/index`: tirar `PhotosIndex` de `tests/Feature/EvidencePhotoTest.php` e de `tests/Feature/RegistryScreensTest.php`. O resto dos dois testes continua igual, inclusive a prova com `Edit::class`.
- Cenário de navegador: arquivo `.mjs` em `tests/visual/`, no formato dos que já existem. Prefira ampliar o cenário citado na task a criar outro.

## CONCLUÍDO QUANDO
- [ ] As três fases têm commit e os 4 gates verdes
- [ ] Relatório e caixa-preta conferidos, e as telas alteradas vistas por uma pessoa

## COMO INICIAR (fora do loop, ao comando do responsável)
```
bash .loop-enginner/visual/prontidao.sh .loop-enginner/PHASES-ciclo4-ajustes.md
loop-enginner run .loop-enginner/PHASES-ciclo4-ajustes.md
```
A aplicação da porta 8900 usa o mesmo código que o loop altera: não usar o sistema durante o run. Não há migration neste ciclo.
