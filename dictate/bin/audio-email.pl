#!/usr/bin/perl -w

# Toma un archivo slin (.raw), lo convierte a un formato indicado por el usuario y lo envía por email a la dirección indicada.
#	License for all code of this IssabelPBX module can be found in the license file inside the module directory
#	Copyright 2013 Schmooze Com Inc.

use MIME::Base64;
use Net::SMTP;

# Parámetros por defecto
my $to = "xrobau\@gmail.com";
my $from = "dictate\@";
my $subject = "Audio File has been sent";
my $file = undef;
my $attachment = undef;
my $format = "ogg";
my $ct = "audio/$format";

# Importa el nombre de host.
my $hostname = `/bin/hostname`;
chomp ($hostname);
if ($hostname =~ /localhost/) {
	$hostname = "set.your.hostname.com";
}
$from .= $hostname;

# Uso:
my $usage="Usage: --file filename [--attachment filename] [--format (gsm|wav|ogg)] [--to email_address] [--from email_address] [--type content/type] [--subject \"Subject Of Email\"]"; 

# Analiza la línea de comandos..
while (my $cmd = shift @ARGV) {
  chomp $cmd;
  # Mi reino por un 'switch'
  if ($cmd eq "--to") {
	my $tmp = shift @ARGV;
	$to = $tmp if (defined $tmp);
  } elsif ($cmd eq "--subject") {
	my $tmp = shift @ARGV;
	if ($tmp =~ /\^(\")|^(\')/) {
		# Es una cadena entre comillas
		my $delim = $+;   # $+ is 'last match', which is ' or "
		$tmp =~ s/\Q$delim\E//; # Strip out ' or "
		$subject = $tmp;
		while ($tmp = shift @ARGV) {
			if ($tmp =~ /\Q$delim\E/) {
				$tmp =~ s/\Q$delim\E//;
				last;
			}
		$subject .= $tmp;
		}
	} else {
		# Es una sola palabra
		$subject = $tmp;
	}
  } elsif ($cmd eq "--type") {
	my $tmp = shift @ARGV;
	$ct = $tmp if (defined $tmp);
  } elsif ($cmd eq "--from") {
	my $tmp = shift @ARGV;
	$from = $tmp if (defined $tmp);
  } elsif ($cmd eq "--file") {
	my $tmp = shift @ARGV;
	$file = $tmp if (defined $tmp);
  } elsif ($cmd eq "--attachment") {
	my $tmp = shift @ARGV;
	$attachment = $tmp if (defined $tmp);
  } elsif ($cmd eq "--format") {
	my $tmp = shift @ARGV;
	$format = $tmp if (defined $tmp);
  } else {
	die "$cmd not understood\n$usage\n";
  }

}

# Bien. Todas nuestras variables están listas.
# Asegurémonos de que sabemos de un archivo...
die $usage unless $file;
# y de que el archivo existe...
open FILE, $file or die "Error opening $file: $!"; 
# ¿Oh, quizá no se especificó un nombre de adjunto?
$attachment = $file unless ($attachment);

my $encoded="";
# Crea el archivo según el formato que especificó el usuario
# SoX 14.4 (EL9/EL10) eliminó -2/-s: se describe la entrada slin de 16 bits con signo
# con -t raw -b 16 -e signed-integer en su lugar.
open FILE, "sox -t raw -r 8000 -b 16 -c 1 -e signed-integer $file -t $format - |";
$buf = "";
while (read(FILE, $buf, 60*57))  {
	$encoded .= encode_base64($buf);
}
close FILE;

# Ahora que tenemos el archivo, hay que asegurar que el nombre de
# archivo no tenga rutas.
$attachment =~ s/\.\.//g;

# Y eso es prácticamente todo el trabajo duro. Ahora solo creamos las
# cabeceras de la encapsulación MIME:
my $boundary = '------ISSABELPBX_AUDIO_MAIL:'; 
my $dtime = `date`;
chomp $dtime;
my @chrs = ('0' .. '9', 'A' .. 'Z', 'a' .. 'z'); 
foreach (0..16) { $boundary .= $chrs[rand (scalar @chrs)]; } 

my $len = length $encoded;
# cuerpo del mensaje..
my $msg ="Content-Class: urn:content-classes:message
Content-Transfer-Encoding: 7bit
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary=\"$boundary\"
From: $from
Date: $dtime
Reply-To: $from
X-Mailer: audiomail.pl
To: $to
Subject: $subject

This is a multi-part message in MIME format.

--$boundary 
Content-Type: text/plain; charset=\"us-ascii\"
Content-Transfer-Encoding: quoted-printable

An audio file has been sent to you, and is attached to this message.


--$boundary
Content-Type: $ct; name=\"$attachment\"
Content-Transfer-Encoding: base64
Content-Disposition: attachment; filename=\"$attachment.$format\"

$encoded 
--$boundary-- 
";

#print "$msg";
# Ahora solo lo enviamos.
my $smtp = Net::SMTP-> new("127.0.0.1", Debug => 0) or
  die "Net::SMTP::new: $!";
$smtp-> mail($from);
$smtp-> recipient($to);
$smtp-> data();
$smtp-> datasend($msg);
$smtp-> dataend();

