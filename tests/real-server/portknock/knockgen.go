package main

// Harness copy: reuses the sample client's GetMD5Hash/GetAESEncrypted unchanged but takes the
// source IP from -ip (the sample asks checkip.dyndns.com) and prints "user:payload" instead of
// sending the UDP packet. The password is read from a file, never argv.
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
