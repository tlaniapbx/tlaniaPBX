#!/usr/bin/env python3
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later

"""Serialize an HTML form the way a browser submits it.

Usage: formpost.py PAGE.html FORM_ID [name=value ...] > body
       formpost.py PAGE.html FORM_ID --names     (list field names)

Collects the successful controls of <form id=FORM_ID> (text/hidden/password
inputs, checked checkboxes/radios, the selected option of each <select>,
textareas; disabled controls and buttons are skipped), applies the overrides
(name=value replaces every value of that name; name= with empty value keeps an
empty field; -name drops it; +name=value appends one more value) and prints an
application/x-www-form-urlencoded body. Standard library only.
"""
import sys
from html.parser import HTMLParser
from urllib.parse import urlencode


class FormParser(HTMLParser):
    def __init__(self, form_id):
        super().__init__(convert_charrefs=True)
        self.form_id = form_id
        self.in_form = False
        self.found = False
        self.depth = 0
        self.fields = []            # [name, value]
        self.select = None          # [name, multiple, options[(value, selected)]]
        self.option = None          # [value_or_None, selected, text]
        self.textarea = None        # [name, text]

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            if not self.in_form and a.get("id") == self.form_id:
                self.in_form = True
                self.found = True
                self.depth = 1
            elif self.in_form:
                self.depth += 1
            return
        if not self.in_form:
            return
        disabled = "disabled" in a
        name = a.get("name")
        if tag == "input" and name and not disabled:
            typ = (a.get("type") or "text").lower()
            if typ in ("submit", "button", "image", "reset", "file"):
                return
            if typ in ("checkbox", "radio"):
                if "checked" in a:
                    self.fields.append([name, a.get("value", "on")])
                return
            self.fields.append([name, a.get("value", "")])
        elif tag == "select":
            self.select = [name, "multiple" in a, []] if name and not disabled else None
        elif tag == "option" and self.select is not None:
            self._close_option()
            self.option = [a.get("value"), "selected" in a, ""]
        elif tag == "textarea" and name and not disabled:
            self.textarea = [name, ""]

    def _close_option(self):
        if self.option is not None and self.select is not None:
            val = self.option[0] if self.option[0] is not None else self.option[2].strip()
            self.select[2].append((val, self.option[1]))
        self.option = None

    def handle_data(self, data):
        if self.option is not None:
            self.option[2] += data
        if self.textarea is not None:
            self.textarea[1] += data

    def handle_endtag(self, tag):
        if tag == "form" and self.in_form:
            self.depth -= 1
            if self.depth == 0:
                self.in_form = False
            return
        if tag == "option":
            self._close_option()
        elif tag == "select" and self.select is not None:
            self._close_option()
            name, multiple, opts = self.select
            chosen = [v for v, s in opts if s]
            if not multiple and not chosen and opts:
                chosen = [opts[0][0]]
            if not multiple:
                chosen = chosen[-1:]
            for v in chosen:
                self.fields.append([name, v])
            self.select = None
        elif tag == "textarea" and self.textarea is not None:
            self.fields.append(self.textarea)
            self.textarea = None


def main(argv):
    if len(argv) < 3:
        sys.stderr.write(__doc__)
        return 2
    with open(argv[1], encoding="utf-8", errors="replace") as fh:
        page = fh.read()
    p = FormParser(argv[2])
    p.feed(page)
    if not p.found:
        sys.stderr.write("formpost: form id=%s not found in %s\n" % (argv[2], argv[1]))
        return 3
    fields = p.fields
    if argv[3:] == ["--names"]:
        print("\n".join(sorted({n for n, _ in fields})))
        return 0
    for ov in argv[3:]:
        if ov.startswith("-") and "=" not in ov:
            fields = [f for f in fields if f[0] != ov[1:]]
            continue
        name, _, value = ov.partition("=")
        if name.startswith("+"):
            fields.append([name[1:], value])
            continue
        if any(f[0] == name for f in fields):
            kept, done = [], False
            for f in fields:
                if f[0] == name:
                    if not done:
                        kept.append([name, value])
                        done = True
                else:
                    kept.append(f)
            fields = kept
        else:
            fields.append([name, value])
    sys.stdout.write(urlencode([(n, "" if v is None else v) for n, v in fields]))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
