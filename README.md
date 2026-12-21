# DBTG Surveys – WordPress-plugin

Surveys maken of importeren, op de site plaatsen en alle antwoorden per survey bekijken en exporteren.

## Installeren
1. WordPress → **Plugins → Nieuwe plugin → Plugin uploaden** → kies `dbtg-surveys.zip` → **Activeren**.
2. In het menu verschijnt **Surveys**.

## Een survey plaatsen
- **Importeren:** Surveys → *Importeren* → upload een `.json`-bestand (bijv. `examples/marseille-2026.json`). Je krijgt een concept: controleer het en klik op **Publiceren**.
- **Zelf maken:** Surveys → *Nieuwe survey*. Met de builder voeg je onderdelen en vragen toe (sterren, open vragen, meerkeuze, matrix, e-mail).
- **Hergebruiken:** in het overzicht klik je bij een survey op *Dupliceren* (bijv. Marseille → Lima).

## Delen
- **Directe link:** `jouwsite.org/survey/<naam>/`. Standaard is dit een losse pagina in de huisstijl van de survey; in *Instellingen* kun je kiezen voor weergave binnen het thema.
- **In een pagina:** plaats de shortcode `[dbtg_survey id="123"]` (staat in het vak *Delen*).

## Antwoorden
- Surveys → *Antwoorden*, of de knop **Antwoorden bekijken** bij een survey.
- **Samenvatting:** gemiddelden en verdeling per vraag, de matrix per sessie en alle open antwoorden.
- **Alle antwoorden:** elke inzending afzonderlijk; losse inzendingen (bijv. tests) kun je verwijderen.
- **CSV (Excel):** één regel per invuller en één kolom per vraag of sessie.
- Optioneel krijg je per nieuw antwoord een e-mail (*Instellingen → Melding naar*).
- *Survey gesloten* aanvinken = geen nieuwe antwoorden meer; bestaande blijven bewaard.

Let op: wordt een survey **definitief** verwijderd (prullenbak legen), dan worden ook de antwoorden verwijderd.

## Spamfilter en privacy
Er zit een onzichtbaar spamveld in, een minimale invultijd en een limiet per IP-adres. IP-adressen worden alleen gehasht opgeslagen, niet leesbaar.

## Survey-formaat (JSON) — voor Claude of handwerk
```json
{
  "title": "DBTG Feedback Survey – Lima 2027",
  "settings": { "notify": "korin@drybulkterminals.org", "layout": "standalone" },
  "header": { "logo": "https://… of data:image/png;base64,…", "bars": ["Regel 1", "Regel 2"] },
  "intro": "Introductietekst",
  "theme": { "primary": "#009FE3", "dark": "#0D2C3B" },
  "submit_label": "Send my feedback",
  "thank_you": "<p><strong>Thank you!</strong></p>",
  "footer": "Voettekst",
  "sections": [
    { "title": "1. Overall", "questions": [
      { "id": "overall", "type": "stars", "name": "Overall satisfaction", "label": "How satisfied…?", "required": true },
      { "id": "highlight", "type": "text", "name": "Highlight", "label": "What was…?" },
      { "id": "level", "type": "choice", "label": "…?", "options": ["A", "B"], "multiple": false, "comment": true, "comment_label": "Feel free to elaborate" },
      { "id": "sessions", "type": "grid", "label": "Rate the sessions", "hint": "1 = poor, 5 = excellent", "row_header": "Session",
        "columns": ["1","2","3","4","5","Did not attend"], "rows": [ { "label": "Spreker, Bedrijf", "sub": "Titel" } ] },
      { "id": "contact", "type": "short", "label": "Name and email", "respondent": true }
    ] }
  ]
}
```
Types: `stars`, `text` (lang), `short` (kort), `email`, `choice`, `grid`, `info` (alleen tekst).
`name` = korte naam in rapport/CSV. `respondent: true` = toon dit antwoord als naam van de invuller.
Een logo als `data:image/…` wordt bij het importeren automatisch in de mediabibliotheek gezet.

Wijzig na de eerste antwoorden geen `id` van een vraag of de tekst van matrix-rijen; anders worden bestaande antwoorden losgekoppeld.
