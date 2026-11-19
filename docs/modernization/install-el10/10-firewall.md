# Paso 10: firewall (firewalld → firewall de Issabel)

AlmaLinux 10 trae firewalld activo con la zona `public` permitiendo solo `ssh`,
`cockpit` y `dhcpv6-client`. Con eso, desde la red **no se llega a la web ni a SIP
ni a RTP** (todo lo demás termina en `reject with icmpx admin-prohibited`):

```sh
curl -sk -o /dev/null -w '%{http_code}\n' https://<servidor>/     # 000 desde otra máquina
```

El firewall de Issabel (módulo security, `issabel-firewall.service`, tabla nftables
`inet issabel`) no convive con firewalld: si firewalld está activo, `fwconfig` solo
carga la ruta de bloqueo de fail2ban y avisa:

```
firewalld is active. The Issabel firewall manages nftables directly and cannot run
together with firewalld ... Stop and disable firewalld (systemctl disable --now firewalld)
```

## Reglas por defecto del firewall de Issabel

Antes de activarlo conviene revisarlas (`/var/www/db/iptables.db`). Aceptan desde
cualquier origen: SSH (22), HTTP/HTTPS, SIP UDP 5004-5082, SIP TCP 5060, SIP-TLS
5061, RTP 10000-20000, IAX2 4569, XMPP 5222/5281, WebRTC 8088-8089, correo
(25, 110, 143, 993, 995), DNS, TFTP, DHCP, ICMP y las conexiones establecidas;
rechazan el resto. **SSH está permitido**: activarlo no corta la sesión.

```sh
sqlite3 -header /var/www/db/iptables.db "select * from filter order by rule_order"
sqlite3 -header /var/www/db/iptables.db "select id,name,details from port"
```

## Cambio (en este orden, en un solo paso para no dejar el equipo abierto)

1. Desactivar firewalld: `systemctl disable --now firewalld`. **fail2ban se detiene con
   él** (su unidad tiene `PartOf=firewalld.service`): volver a iniciarlo con
   `systemctl start fail2ban` (en el siguiente arranque inicia solo).
2. Activar el firewall de Issabel: en la web, **Seguridad → Firewall → Activate
   FireWall**. Sin navegador, la misma acción con la sesión de admin y su token
   CSRF (la página lo publica como `var sec_csrf = "..."`):

```sh
ST=$(grep -aoE 'var sec_csrf = "[a-f0-9]{64}"' pagina_sec_rules.html | grep -oE '[a-f0-9]{64}')
curl -sk -b cookies -H "X-CSRF-Token: $ST" \
     --data menu=sec_rules --data activatefirewall=1 --data rawmode=yes https://127.0.0.1/index.php
# {"status":"success","message":"The firewall has been activated"}
```

## Verificación

```sh
systemctl is-active firewalld issabel-firewall    # inactive active
nft list tables                                    # table inet issabel
curl -sk -o /dev/null -w '%{http_code}\n' https://<servidor>/   # 200 desde otra máquina
```

`issabel-firewall.service` vuelve a cargar las reglas en cada arranque.
