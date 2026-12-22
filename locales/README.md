# Locales

Translation sources are `en_GB.po` and `pt_BR.po`. GLPI reads the compiled
`.mo` files, so **every `.po` change must be followed by recompiling the
`.mo` files** — otherwise the interface keeps showing the old (or English)
strings even though the `.po` is up to date.

Recompile from the repository root:

```bash
python3 locales/compile_mo.py locales/pt_BR.po locales/en_GB.po
```

Then commit the regenerated `locales/pt_BR.mo` and `locales/en_GB.mo`
together with the `.po` changes.
