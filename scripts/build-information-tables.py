#!/usr/bin/env python3
"""Bundle the V1.2 consultation tables for the standalone ClubHouse deployment."""
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
INDEX = ROOT / "consultazione/INDICE-tabelle.md"
DESTINATION = ROOT / "ClubHouse/src/information-tables.json"


def cells(line):
    return [cell.strip().replace(r"\*", "*") for cell in line.strip().strip("|").split("|")]


entries = []
for label, relative in re.findall(r"^- \[([^]]+)\]\((tabelle/[^)]+\.md)\)", INDEX.read_text(), re.M):
    if relative in {
        "tabelle/legenda-e-condizioni-delle-schede-star-player.md",
        "tabelle/grail-knight-blitzer-profilo-illustrato.md",
        "tabelle/team-draft-list.md",
        "tabelle/registro-delle-partite-retro-della-team-draft-list.md",
    }:
        continue  # Explanatory prose, illustrated player profile, and team forms.
    source = INDEX.parent / relative
    content = source.read_text()
    page = re.search(r"\*\*Riferimento della fonte:\*\* Pagina ([^—]+)", content)
    lines = content.splitlines()
    table = []
    for line in lines:
        if line.startswith("|"):
            table.append(cells(line))
        elif table:
            break
    if len(table) >= 2 and all(re.fullmatch(r":?-{3,}:?", cell) for cell in table[1]):
        table.pop(1)
    diagram = re.search(r"```text\n(.*?)\n```", content, re.S)
    caption = re.search(r"^\*([^*\n][^\n]*)\*$", content, re.M)
    code_legend = re.search(r"^P = .+$", content, re.M)
    notes = re.findall(r"^> \*\*(?:Correzione editoriale[^*]*|Nota editoriale[^*]*|Refuso della fonte):\*\* (.+)$", content, re.M)
    entries.append({
        "id": source.stem,
        "title": label.replace("tabella - ", "Tabella — ").replace("Tabella della", "Tabella della"),
        "page": page.group(1).strip() if page else "",
        "headers": table[0] if table else [],
        "rows": table[1:] if table else [],
        "diagram": diagram.group(1) if diagram else "",
        "caption": caption.group(1) if caption else "",
        "legend": code_legend.group(0) if code_legend else "",
        "notes": notes,
    })

DESTINATION.write_text(json.dumps(entries, ensure_ascii=False, indent=2) + "\n")
print(f"Bundled {len(entries)} reference tables into {DESTINATION}")
