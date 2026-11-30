#!/bin/sh
set -u
H=/src/helper/bareos-webui-confwriter
D=/etc/bareos/bareos-dir.d; SD=/etc/bareos/bareos-sd.d
mkdir -p $D/storage $D/job $D/jobdefs $D/pool $D/director $SD/device /backup/vol /srv/rootonly /var/lib/bareos/storage
printf 'Director {\n  Name = bareos-dir\n}\n' > $D/director/d.conf
cat > $D/storage/File.conf <<'X'
Storage {
  Name = File
  Address = bareos                # N.B. Use a fully qualified name here (do not use "localhost" here).
  Password = "segredo-do-sd"
  Device = FileStorage
  Media Type = File
  Maximum Concurrent Jobs = 10 # should be high enough
}
X
cat > $SD/device/FileStorage.conf <<'X'
Device {
  Name = FileStorage
  Media Type = File
  Archive Device = /backup/vol
  Label Media = yes
  Count = 10
}
X
printf 'JobDefs {\n  Name = DefaultJob\n  Storage = File   # padrão\n}\n' > $D/jobdefs/DefaultJob.conf
for b in bareos-dir bareos-sd; do cat > /usr/sbin/$b <<X
#!/bin/sh
[ -f /tmp/fail-$b ] && { echo "$b CONFIG ERROR"; exit 1; }
exit 0
X
chmod +x /usr/sbin/$b; done
cat > /usr/local/bin/bconsole <<'X'
#!/bin/sh
in=$(cat)
if echo "$in" | grep -q "list volumes"; then
  if [ -f /tmp/vols ]; then echo '{"jsonrpc":"2.0","id":null,"result":{"volumes":{"full":[{"volumename":"financeiro-0001","mediatype":"File-financeiro"}]}}}';
  else echo '{"jsonrpc":"2.0","id":null,"result":{"volumes":{"full":[{"volumename":"Full-0002","mediatype":"File"}]}}}'; fi
fi
X
chmod +x /usr/local/bin/bconsole; touch /etc/bareos/bconsole.conf
useradd -m bareos 2>/dev/null; chown -R bareos /etc/bareos /backup/vol /var/lib/bareos; chmod 755 /srv/rootonly
run() { printf '%s' "$1" | su -s /bin/sh bareos -c "php $H" | php -r '$r=json_decode(stream_get_contents(STDIN),true);
  if(!$r["ok"]) { echo "ERRO: ", $r["error"], "\n"; }
  elseif(isset($r["storages"])) { foreach($r["storages"] as $s) echo "  ", $s["name"], " path=", $s["path"], " media=", $s["media_type"], " managed=", var_export($s["managed"],true), " used_by=", implode(",",$s["used_by"]), " fs=", $s["mount"]["fstype"]??"-", " livre=", isset($s["free"])?round($s["free"]/1e9)."GB":"-", " gravável=", var_export($s["writable"]??null,true), "\n"; }
  else { unset($r["ok"],$r["director"]); echo "OK: ", json_encode($r, JSON_UNESCAPED_SLASHES), "\n"; }'; }
echo "== lista inicial"; run '{"mode":"storage_list"}'
echo "== criar financeiro em /backup/vol/financeiro (cria diretório)"; run '{"mode":"storage_create","name":"financeiro","path":"/backup/vol/financeiro/","create_dir":true,"description":"Setor financeiro"}'
cat $SD/device/financeiro.conf $D/storage/financeiro.conf; ls -ld /backup/vol/financeiro
echo "== recusas"
run '{"mode":"storage_create","name":"financeiro","path":"/backup/vol/outro","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"/backup/vol/financeiro","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"/etc/bareos/x","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"/backup/vol/../../etc","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"backup/rel","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"/backup/vol/nao-existe"}'
run '{"mode":"storage_create","name":"outro","path":"/srv/rootonly/x","create_dir":true}'
run '{"mode":"storage_create","name":"outro","path":"/backup/vol/a b","create_dir":true}'
echo "== permitido em /var/lib/bareos/storage"; run '{"mode":"storage_create","name":"local","path":"/var/lib/bareos/storage/local","create_dir":true}'
echo "== bareos-sd -t falhando -> nada fica (nem o diretório criado)"; touch /tmp/fail-bareos-sd
run '{"mode":"storage_create","name":"falha","path":"/backup/vol/falha","create_dir":true}'; rm /tmp/fail-bareos-sd
ls $SD/device $D/storage | tr '\n' ' '; ls -d /backup/vol/falha 2>&1 | tail -1
echo "== lista"; run '{"mode":"storage_list"}'
echo "== excluir File (usado pelo DefaultJob) -> recusar"; run '{"mode":"storage_delete","name":"File"}'
echo "== excluir financeiro com volume no catálogo -> recusar"; touch /tmp/vols; run '{"mode":"storage_delete","name":"financeiro"}'; rm /tmp/vols
echo "== excluir financeiro"; run '{"mode":"storage_delete","name":"financeiro"}'; ls $SD/device $D/storage | tr '\n' ' '; ls -d /backup/vol/financeiro
