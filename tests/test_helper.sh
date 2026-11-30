#!/bin/sh
set -u
H=/src/helper/bareos-webui-confwriter
find /src -name '*.php' -o -name '*.phtml' -o -name 'bareos-webui-confwriter' | while read f; do php -l "$f" | grep -v "^No syntax errors" ; done
mkdir -p /etc/bareos/bareos-dir.d/client /etc/bareos/bareos-dir.d/fileset /etc/bareos/bareos-dir.d/schedule /etc/bareos/bareos-dir.d/job /etc/bareos/bareos-dir.d/director
printf 'Director {\n  Name = localhost-dir\n  Password = "x"\n}\n' > /etc/bareos/bareos-dir.d/director/bareos-dir.conf
cat > /usr/sbin/bareos-dir <<'X'
#!/bin/sh
if [ -f /tmp/fail ]; then echo "bareos-dir: ERROR in parse: Could not find config Resource Pool \"Nope\""; exit 1; fi
exit 0
X
chmod +x /usr/sbin/bareos-dir
useradd -m bareos 2>/dev/null; chown -R bareos /etc/bareos
run() { printf "%s
" "$1" | su -s /bin/sh bareos -c "php $H"; echo " [rc=$?]"; }
B='{"name":"web01-backup","client":"web01-fd","description":"Servidor web","new_fileset":{"name":"web01-fs","include":"/etc\n C:\\Dados \n\n/var/www","exclude":"/var/www/cache","compression":"GZIP","signature":"XXH128","windows":true,"one_fs":false},"new_schedule":{"name":"web01-agenda","preset":"monthly","time":"22:30"},"storage":"File","pool":"Full","messages":"Standard","level":"Incremental","priority":10}'
echo "== preview"; printf "%s" "{\"mode\":\"preview\",\"backup\":$B}" | su -s /bin/sh bareos -c "php $H" | php -r '$r=json_decode(stream_get_contents(STDIN),true); echo $r["ok"]?"OK\n":"FAIL\n"; echo $r["preview"] ?? $r["error"];'
echo "== fail -t (rollback)"; touch /tmp/fail; run "{\"mode\":\"apply\",\"backup\":$B}"; rm /tmp/fail; ls /etc/bareos/bareos-dir.d/*/
echo "== apply"; run "{\"mode\":\"apply\",\"backup\":$B}"; ls -l /etc/bareos/bareos-dir.d/*/
echo "== duplicate"; run "{\"mode\":\"apply\",\"backup\":$B}"
echo "== bad name"; run '{"mode":"preview","backup":{"name":"x y","client":"c","fileset":"f","jobdefs":"DefaultJob"}}'
echo "== injection in path"; run '{"mode":"preview","backup":{"name":"x","client":"c","jobdefs":"DefaultJob","new_fileset":{"name":"f","include":"/etc\"\n}\nJob {"}}}'
echo "== injection in run"; run '{"mode":"preview","backup":{"name":"x","client":"c","jobdefs":"DefaultJob","fileset":"f","new_schedule":{"name":"s","preset":"custom","runs":"Full sun at 1:00; @/etc/passwd"}}}'
echo "== no acl"; run '{"mode":"preview","backup":{"name":"x","client":"c","fileset":"f"}}'
echo "== jobdefs only + custom"; run '{"mode":"preview","backup":{"name":"x","client":"c","fileset":"LinuxAll","jobdefs":"DefaultJob","new_schedule":{"name":"s2","preset":"custom","runs":"Full 1st sat at 21:00\nIncremental mon-fri at 22:30"}}}'
echo "== client"; run '{"mode":"apply","client":{"name":"db01-fd","address":"10.0.0.5","description":"Banco"}}'; cat /etc/bareos/bareos-dir.d/client/db01-fd.conf
echo "== client bad addr"; run '{"mode":"apply","client":{"name":"db02-fd","address":"10.0.0.5\nPassword"}}'
echo "== as root"; echo '{}' | php $H; echo " [rc=$?]"
