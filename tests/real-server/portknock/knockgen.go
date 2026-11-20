package main

// Copia de arnés: reutiliza GetMD5Hash/GetAESEncrypted del cliente de ejemplo sin cambios pero toma la
// IP de origen de -ip (el ejemplo consulta checkip.dyndns.com) e imprime "user:payload" en lugar de
// enviar el paquete UDP. La contraseña se lee de un archivo, nunca por argv.
import (
	"flag"
	"fmt"
	"os"
	"strings"
	"time"
)

func main() {
	user := flag.String("user", "", "user")
	pwFile := flag.String("password-file", "", "file holding the password")
	ip := flag.String("ip", "", "source IP")
	svc := flag.String("servicios", "", "services")
	off := flag.Int64("offset", 0, "timestamp offset (s)")
	flag.Parse()
	b, err := os.ReadFile(*pwFile)
	if err != nil { fmt.Fprintln(os.Stderr, err); os.Exit(1) }
	data := fmt.Sprintf("%d:%s:%s", time.Now().Unix()+*off, *ip, *svc)
	payload, err := GetAESEncrypted(data, GetMD5Hash(strings.TrimRight(string(b), "\r\n")))
	if err != nil { fmt.Fprintln(os.Stderr, err); os.Exit(1) }
	fmt.Printf("%s:%s\n", *user, payload)
}
