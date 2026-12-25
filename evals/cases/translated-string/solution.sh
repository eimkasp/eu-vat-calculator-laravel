python3 - <<'PY'
import re
text = {
    'bg': 'Сравняваме всеки сигнал с официалния източник.', 'cs': 'Každé hlášení porovnáváme s oficiálním zdrojem.', 'da': 'Vi sammenligner hver indberetning med den officielle kilde.',
    'de': 'Wir gleichen jede Meldung mit der offiziellen Quelle ab.', 'el': 'Συγκρίνουμε κάθε αναφορά με την επίσημη πηγή.', 'en': 'We compare every report with the official source.',
    'es': 'Comparamos cada aviso con la fuente oficial.', 'et': 'Võrdleme iga teadet ametliku allikaga.', 'fi': 'Vertaamme jokaista ilmoitusta viralliseen lähteeseen.',
    'fr': 'Nous comparons chaque signalement avec la source officielle.', 'ga': 'Cuirimid gach tuairisc i gcomparáid leis an bhfoinse oifigiúil.', 'hr': 'Svaku prijavu uspoređujemo sa službenim izvorom.',
    'hu': 'Minden bejelentést összevetünk a hivatalos forrással.', 'it': 'Confrontiamo ogni segnalazione con la fonte ufficiale.', 'lt': 'Kiekvieną pranešimą palyginame su oficialiu šaltiniu.',
    'lv': 'Katru ziņojumu salīdzinām ar oficiālo avotu.', 'mt': 'Inqabblu kull rapport mas-sors uffiċjali.', 'nl': 'We vergelijken elke melding met de officiële bron.',
    'pl': 'Każde zgłoszenie porównujemy z oficjalnym źródłem.', 'pt': 'Comparamos cada comunicação com a fonte oficial.', 'ro': 'Comparăm fiecare sesizare cu sursa oficială.',
    'sk': 'Každé hlásenie porovnávame s oficiálnym zdrojom.', 'sl': 'Vsako prijavo primerjamo z uradnim virom.', 'sv': 'Vi jämför varje rapport med den officiella källan.',
}
for locale, sentence in text.items():
    path = f'lang/{locale}/ui.php'
    strings = open(path).read()
    # English is written with [ ], the other languages the way var_export() writes them.
    strings, count = re.subn(r"(\n *'rate_report' =>\s+(?:\[|array \()\n( +))", lambda match: match.group(1) + "'compared' => '" + sentence.replace("'", "\\'") + "',\n" + match.group(2), strings, count=1)
    assert count == 1, locale
    open(path, 'w').write(strings)
path = 'resources/views/livewire/rate-report-form.blade.php'
view = open(path).read()
at = view.rindex('<button', 0, view.index("ui.rate_report.submit"))
view = view[:at] + """<p class="text-sm text-ink-muted">{{ __('ui.rate_report.compared') }}</p>\n                """ + view[at:]
open(path, 'w').write(view)
PY
