#!/bin/sh
# Gera serveloja-X.Y.Z.zip, pronto para "Configurações → Módulos" do Perfex. Uso: ./empacotar.sh
set -e
cd "$(dirname "$0")"
versao=$(sed -n 's/^Version: *//p' serveloja/serveloja.php | head -1)
zip="serveloja-$versao.zip"
rm -f "$zip"
COPYFILE_DISABLE=1 zip -rqX "$zip" serveloja -x '*.DS_Store'
cp LICENSE serveloja/ 2>/dev/null && COPYFILE_DISABLE=1 zip -qX "$zip" serveloja/LICENSE && rm serveloja/LICENSE
echo "$zip"
