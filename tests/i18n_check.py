import glob, json, re, subprocess, sys
# Checks that every string shown by the module has a pt_BR translation.
# Usage: python3 tests/i18n_check.py <repository root>

root = sys.argv[1]
def po_unescape(s):
    return re.sub(r'\\(.)', lambda m: {'n': '\n', '\\': '\\', '"': '"'}.get(m.group(1), m.group(0)), s)


po_text = open(root + '/module/Wizard/language/pt_BR.po', encoding='utf-8').read()
translated = {po_unescape(m) for m in re.findall(r'^msgid "(.*)"$', po_text, re.M)} - {''}
empty = [po_unescape(k) for k, v in re.findall(r'^msgid "(.*)"\nmsgstr "(.*)"$', po_text, re.M) if k and not v]
print("empty msgstr:", empty)

SQ = r"'((?:[^'\\]|\\.)*)'"
DQ = r'"((?:[^"\\]|\\.)*)"'


def unsq(s):  # PHP single-quoted string semantics
    return s.replace("\\\\", "\\").replace("\\'", "'")


def undq(s):  # the double-quoted strings we use only contain \n and \\ escapes
    return s.replace("\\n", "\n").replace('\\"', '"').replace("\\\\", "\\")


used = set()
for f in glob.glob(root + '/module/Wizard/view/wizard/wizard/*.phtml'):
    s = open(f, encoding='utf-8').read()
    used |= {unsq(m) for m in re.findall(r"\$t\(" + SQ + r"\)", s)}
    used |= {unsq(m) for m in re.findall(r"translate\(" + SQ + r", 'wizard'\)", s)}
    used |= {unsq(m) for m in re.findall(r"\$options\([^,]+, '\w+', " + SQ, s)}

c = open(root + '/module/Wizard/src/Wizard/Controller/WizardController.php', encoding='utf-8').read()
used |= {unsq(m) for m in re.findall(r"->tr\(" + SQ + r"\)", c)}

md = open(root + '/module/Wizard/src/Wizard/Model/WizardModel.php', encoding='utf-8').read()
used |= {unsq(m) for m in re.findall(r"->error\(" + SQ, md)}
used |= {undq(m) for m in re.findall(r"->error\(" + DQ, md)}

cfg = open(root + '/module/Wizard/config/module.config.php', encoding='utf-8').read()
used |= {unsq(m) for m in re.findall(r"'label' => " + SQ, cfg)}

h = open(root + '/helper/bareos-webui-confwriter', encoding='utf-8').read()
used |= {unsq(m) for m in re.findall(r"fail\(" + SQ, h)}
used |= {undq(m) for m in re.findall(r"fail\(" + DQ, h)}
labels = {unsq(m) for m in re.findall(r"(?:name_of|text_of)\(\$\w+, '\w+', " + SQ, h)}
used |= {'client', 'fileset', 'schedule', 'job'}

missing = sorted(used - translated)
unused = sorted(translated - used - labels)
labels_missing = sorted(labels - translated)
print(f"strings in code: {len(used)} | labels in helper: {len(labels)} | translations: {len(translated)}")
print("MISSING translations:", json.dumps(missing, ensure_ascii=False, indent=1))
print("Helper labels without translation (kept in English):", labels_missing)
print("Unused translations:", json.dumps(unused, ensure_ascii=False))
print("(\"Unused\" strings may still be used through arrays such as $fileStatus or the level names.)")
sys.exit(1 if missing or empty else 0)
