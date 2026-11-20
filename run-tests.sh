#!/usr/bin/env bash
# Uso: ./run-tests.sh [full|red]
#   full (padrão): roda tudo (PHPUnit unit + JS) e grava o resultado dos vermelhos
#   red: reexecuta apenas os testes que falharam na última rodada
set -u
cd "$(dirname "$0")"
mode="${1:-full}"
PHPUNIT="${PHPUNIT:-../../../vendor/bin/phpunit}"
CACHE=.phpunit.cache/test-results
rc=0
if [ "$mode" = red ]; then
  filter=$(php -r '$d=@json_decode(@file_get_contents($argv[1]),true);$f=[];foreach(($d["defects"]??[]) as $k=>$_)$f[]=preg_quote(str_replace("::","::",$k),"/");echo implode("|",$f);' "$CACHE")
  if [ -n "$filter" ]; then "$PHPUNIT" -c phpunit.xml --cache-result --cache-directory=.phpunit.cache --filter "$filter" || rc=1
  else echo "PHP: nenhum vermelho registrado"; fi
  # JS: sem cache de falhos; reexecuta (suíte de ~0,1s)
  node --test --test-reporter=spec Tests/js/*.test.js || rc=1
else
  "$PHPUNIT" -c phpunit.xml --cache-result --cache-directory=.phpunit.cache || rc=1
  node --test Tests/js/*.test.js || rc=1
fi
exit $rc
