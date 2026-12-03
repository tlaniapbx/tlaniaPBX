#!/usr/bin/perl -w
#
# Julien BLACHE <julien.blache@linbox.com>
#
# Released under the terms of the GNU General Public License *v2* as published by
# the Free Software Foundation.
# analizador de la configuración de amportal para retrieve_*.pl

# misma decodificación que load_amportal_conf de tlaniapbx_engine: se quitan las comillas envolventes; de lo
# contrario se descartan los espacios finales (uno escapado se queda) y \c -> c
sub amportal_unescape
{
	my $v = $_[0];
	$v =~ s/[\r\n]+\z//;
	$v =~ s/^\s+//;
	if (length($v) >= 2 && $v =~ /\A(["'])(.*)\1\z/s) {
		return $2;
	}
	if ($v =~ /\A(.*\S)?(\s*)\z/s) {
		my ($head, $tail) = (defined $1 ? $1 : '', $2);
		$head .= substr($tail, 0, 1) if ($tail ne '' && substr($head, -1) eq '\\');
		$v = $head;
	}
	$v =~ s/\\(.?)/$1/gs;
	return $v;
}

sub parse_amportal_conf
{
	my $filename = $_[0];
	my %ampconf = (
		AMPDBENGINE => "mysql",
		AMPDBNAME => "asterisk",
		AMPENGINE => "asterisk",
	);
	
	open(AMPCONF, $filename) or die "Cannot open $filename ($!)";
	
	while (<AMPCONF>)
	{
		if ($_ =~ /^\s*([a-zA-Z0-9_]+)\s*=(.*)$/s)
		{
			$ampconf{$1} = amportal_unescape($2);
		}
	}
	close(AMPCONF);
	
	return \%ampconf;
}

# perl depende de esto
1;
