#!/bin/sh
set -u
H=/src/helper/bareos-webui-confwriter
D=/etc/bareos/bareos-dir.d
mkdir -p $D/job $D/jobdefs $D/fileset $D/schedule $D/director /etc/bareos/bareos-sd.d/device /backup/vol
printf 'Director {\n  Name = bareos-dir\n}\n' > $D/director/d.conf
printf 'Device {\n  Name = FileStorage\n  Archive Device = /backup/vol\n}\n' > /etc/bareos/bareos-sd.d/device/FileStorage.conf
printf 'Job {\n  Name = alvo\n  Type = Backup\n  Client = c\n  FileSet = alvo-fs\n  Schedule = "alvo-agenda"\n}\n' > $D/job/alvo.conf
printf 'FileSet {\n  Name = alvo-fs\n  Include { File = /etc }\n}\n' > $D/fileset/alvo-fs.conf
printf 'Schedule {\n  Name = alvo-agenda\n  Run = Full sun at 1:00\n}\n' > $D/schedule/alvo-agenda.conf
# outro job que usa o mesmo schedule (com espaço no nome da diretiva)
printf 'Job {\n  Name = outro\n  File Set = LinuxAll\n  Schedule = alvo-agenda\n}\n' > $D/job/outro.conf
# job definido junto com outro recurso no mesmo arquivo -> não removível
printf 'Job {\n  Name = duplo\n}\nJob {\n  Name = duplo2\n}\n' > $D/job/duplo.conf
printf 'Job {\n  Name = herdado\n  JobDefs = DefaultJob\n}\n' > $D/job/herdado.conf

# bareos-dir falso: falha se /tmp/fail existir
cat > /usr/sbin/bareos-dir <<'X'
#!/bin/sh
[ -f /tmp/fail ] && { echo "CONFIG ERROR: resource referenced"; exit 1; }
exit 0
X
# bconsole falso: volumes "Vivo-*" ainda estão no catálogo; outros não
cat > /usr/local/bin/bconsole <<'X'
#!/bin/sh
in=$(cat)
v=$(echo "$in" | sed -n 's/^list volume=//p')
[ -f /tmp/bconsole-down ] && exit 1
case "$v" in
  Vivo-*) echo '{"jsonrpc":"2.0","id":null,"result":{"volume":{"mediaid":"1","volumename":"'$v'"}}}' ;;
  *) echo '{"jsonrpc":"2.0","id":null,"result":{"volume":{}}}' ;;
esac
X
chmod +x /usr/sbin/bareos-dir /usr/local/bin/bconsole
touch /etc/bareos/bconsole.conf
echo dados > /backup/vol/Morto-0001; echo dados > /backup/vol/Vivo-0002; echo segredo > /etc/segredo
ln -s /etc/segredo /backup/vol/Link-0003
useradd -m bareos 2>/dev/null; chown -R bareos /etc/bareos /backup/vol

run() { printf '%s' "$1" | su -s /bin/sh bareos -c "php $H"; echo " [rc=$?]"; }
echo "== plan alvo (fileset removível, schedule usado por 'outro')"; run '{"mode":"delete_plan","job":"alvo"}'
echo "== plan herdado (sem fileset/schedule próprios)"; run '{"mode":"delete_plan","job":"herdado"}'
echo "== plan duplo (arquivo com 2 recursos -> recusado)"; run '{"mode":"delete_plan","job":"duplo"}'
echo "== plan inexistente"; run '{"mode":"delete_plan","job":"nada"}'
echo "== plan nome com ../"; run '{"mode":"delete_plan","job":"../segredo"}'
echo "== delete_config com -t falhando (deve restaurar)"; touch /tmp/fail
run '{"mode":"delete_config","job":"alvo","remove_fileset":true,"remove_schedule":true}'; rm /tmp/fail
ls $D/job $D/fileset $D/schedule | tr '\n' ' '; echo
echo "== delete_config ok (schedule pedido mas em uso -> mantido)"
run '{"mode":"delete_config","job":"alvo","remove_fileset":true,"remove_schedule":true}'
ls $D/job $D/fileset $D/schedule | tr '\n' ' '; echo
echo "== volumes"
run '{"mode":"delete_volume_files","volumes":["Morto-0001","Vivo-0002","Link-0003","Inexistente-9","../../etc/segredo"]}'
run '{"mode":"delete_volume_files","volumes":["Morto-0001","Vivo-0002","Link-0003","Inexistente-9"]}'
ls -la /backup/vol | awk '{print $NF}' | tr '\n' ' '; echo; cat /etc/segredo
echo "== bconsole fora do ar -> recusa"; touch /tmp/bconsole-down; echo x > /backup/vol/Morto-0004; chown bareos /backup/vol/Morto-0004
run '{"mode":"delete_volume_files","volumes":["Morto-0004"]}'; ls /backup/vol | tr '\n' ' '; echo
