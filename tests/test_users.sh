#!/bin/sh
set -u
H=/src/helper/bareos-webui-confwriter
D=/etc/bareos/bareos-dir.d
mkdir -p $D/console $D/profile $D/director
printf 'Director {\n  Name = bareos-dir\n}\n' > $D/director/d.conf
printf 'Profile {\n  Name = "webui-readonly"\n  CommandACL = list\n}\n' > $D/profile/webui-readonly.conf
printf 'Profile {\n  Name = "webui-admin"\n  CommandACL = *all*\n}\n' > $D/profile/webui-admin.conf
printf 'Console {\n  Name = "webadmin"\n  Password = "antiga"\n  Profile = webui-admin-wizard\n  TlsEnable = false\n}\n' > $D/console/webadmin.conf
printf 'Console {\n  Name = bareos-mon\n  Password = "x"\n  CommandACL = status, .status\n  JobACL = *all*\n}\n' > $D/console/bareos-mon.conf
cat > /usr/sbin/bareos-dir <<'X'
#!/bin/sh
[ -f /tmp/fail ] && { echo "CONFIG ERROR"; exit 1; }
exit 0
X
chmod +x /usr/sbin/bareos-dir
useradd -m bareos 2>/dev/null; chown -R bareos /etc/bareos
run() { printf '%s' "$1" | su -s /bin/sh bareos -c "php $H" | php -r '$r=json_decode(stream_get_contents(STDIN),true); if(!$r["ok"]) {echo "ERRO: ", $r["error"], "\n";} elseif(isset($r["users"])) {foreach($r["users"] as $u) echo "  ", $u["name"], " level=", var_export($u["level"],true), " managed=", var_export($u["managed"],true), " profiles=", implode(",",$u["profiles"]), "\n";} else echo "OK: ", implode(" ", $r["files"]), "\n";'; }
echo "== lista inicial"; run '{"mode":"users_list"}'
echo "== criar visualizador"; run '{"mode":"user_create","name":"joao","level":"view","password":"senha-forte-1","description":"Suporte N1"}'
echo "== criar admin2 (nível exclusão; perfil webui-admin-wizard ausente -> deve ser criado)"; run '{"mode":"user_create","name":"admin2","level":"delete","password":"Outra$1Senha$2"}'
cat $D/console/admin2.conf; ls $D/profile; grep -v "^#" $D/profile/webui-admin-wizard.conf | head -4
echo "== trocar senha com \$1 (não pode virar referência)"; run '{"mode":"user_update","name":"joao","password":"ab$1cd$2ef\\\\"}'; run '{"mode":"user_update","name":"joao","password":"ab$1cd$2ef"}'; grep Password $D/console/joao.conf
echo "== rebaixar webadmin para view (admin2 continua completo)"; run '{"mode":"user_update","name":"webadmin","level":"view"}'; grep Profile $D/console/webadmin.conf
echo "== rebaixar admin2 (último completo) -> recusar"; run '{"mode":"user_update","name":"admin2","level":"create"}'
echo "== excluir admin2 (último completo) -> recusar"; run '{"mode":"user_delete","name":"admin2"}'
echo "== excluir bareos-mon (customizado) -> recusar"; run '{"mode":"user_delete","name":"bareos-mon"}'
echo "== duplicado / nome inválido / senha curta / nível inválido"
run '{"mode":"user_create","name":"joao","level":"view","password":"senha-forte-1"}'
run '{"mode":"user_create","name":"../x","level":"view","password":"senha-forte-1"}'
run '{"mode":"user_create","name":"maria","level":"view","password":"curta"}'
run '{"mode":"user_create","name":"maria","level":"root","password":"senha-forte-1"}'
run '{"mode":"user_create","name":"maria","level":"view","password":"senha\"Profile = x"}'
echo "== -t falhando no update -> restaurar"; touch /tmp/fail; cp $D/console/joao.conf /tmp/antes
run '{"mode":"user_update","name":"joao","level":"delete"}'; rm /tmp/fail; cmp /tmp/antes $D/console/joao.conf && echo "restaurado idêntico"
echo "== -t falhando na criação -> nada fica"; touch /tmp/fail; run '{"mode":"user_create","name":"maria","level":"view","password":"senha-forte-1"}'; rm /tmp/fail; ls $D/console
echo "== excluir joao"; run '{"mode":"user_delete","name":"joao"}'
echo "== lista final"; run '{"mode":"users_list"}'
