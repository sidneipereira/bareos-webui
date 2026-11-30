#!/bin/sh
# Fixes server-side translations of bareos-webui on PHP 8.
#
# bareos-webui ships laminas-i18n 2.6, whose gettext loader calls
# array_key_exists() on an ArrayObject, which is a fatal error on PHP 8.
# Bareos 25 "fixed" this by commenting the block out, which also removed
# `return $textDomain;`, so no .mo file is ever loaded and the whole webui
# stays in English whatever language is chosen at login.
#
# This script restores the block using isset() instead of array_key_exists().
# It is idempotent, keeps a backup, and checks the PHP syntax before
# replacing the file. A bareos-webui package upgrade overwrites the file;
# run the script again if translations stop working after an upgrade.
#
# Usage (as root):  sh fix-webui-translations.sh            apply
#                   sh fix-webui-translations.sh --revert   restore the backup
set -eu

WEBUI_DIR="${WEBUI_DIR:-/usr/share/bareos-webui}"
F="$WEBUI_DIR/vendor/laminas/laminas-i18n/src/Translator/Loader/Gettext.php"
BAK="$F.orig-wizard"

die() { echo "ERROR: $*" >&2; exit 1; }
[ "$(id -u)" -eq 0 ] || die "run as root."
[ -f "$F" ] || die "$F not found."

if [ "${1:-}" = "--revert" ]; then
    [ -f "$BAK" ] || die "no backup found ($BAK)."
    cp -p "$BAK" "$F"
    echo "Restored $F from $BAK."
    exit 0
fi

if grep -qF 'isset($textDomain[""])' "$F"; then
    echo "Already fixed: $F"
    exit 0
fi

TMP=$(mktemp)
php -r '
$src = file_get_contents($argv[1]);
$fixed = <<<'"'"'PHPCODE'"'"'
        // Read header entries
        // (isset() instead of array_key_exists(): ArrayObject is not accepted on PHP 8)
        if (isset($textDomain[""])) {
            $rawHeaders = explode("\n", trim($textDomain[""]));

            foreach ($rawHeaders as $rawHeader) {
                if (strpos($rawHeader, ":") === false) {
                    continue;
                }
                list($header, $content) = explode(":", $rawHeader, 2);

                if (trim(strtolower($header)) === "plural-forms") {
                    $textDomain->setPluralRule(PluralRule::fromString($content));
                }
            }

            unset($textDomain[""]);
        }

        fclose($this->file);

        return $textDomain;
PHPCODE;
// Variant 1: block commented out (/* ... */) including the return statement.
$re1 = "~/\\*\\s*\\n(\\s*// Read header entries.*?return \\\$textDomain;\\s*)\\*/~s";
// Variant 2: upstream code using array_key_exists().
$re2 = "~        // Read header entries\\s*\\n\\s*if \\(array_key_exists\\(\x27\x27, \\\$textDomain\\)\\).*?return \\\$textDomain;~s";
$out = preg_replace($re1, $fixed, $src, 1, $n1);
if (!$n1) { $out = preg_replace($re2, $fixed, $src, 1, $n2); } else { $n2 = 0; }
if (!$n1 && !$n2) { fwrite(STDERR, "Unknown Gettext.php layout; nothing changed.\n"); exit(1); }
file_put_contents($argv[2], $out);
echo $n1 ? "Fixed commented-out block.\n" : "Fixed array_key_exists() block.\n";
' "$F" "$TMP" || { rm -f "$TMP"; die "could not patch $F"; }

php -l "$TMP" >/dev/null || { rm -f "$TMP"; die "patched file has a syntax error; nothing changed."; }
[ -f "$BAK" ] || cp -p "$F" "$BAK"
cat "$TMP" > "$F"
rm -f "$TMP"
echo "Patched $F (backup: $BAK). Log in to the webui again to see the translations."
