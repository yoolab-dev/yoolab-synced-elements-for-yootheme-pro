#!/usr/bin/env python3
"""The two pages a11y.e2e.js compares: the same content placed directly, and shown through two synced elements.

Usage: python3 tests/e2e/a11y_pages.py <a site of the lab> <make|drop>
  make: prints the addresses of both pages as JSON · drop: removes the pages and the synced elements of every earlier run
"""

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from site_under_test import JOOMLA, Session, address, database, drop, instance, new_block, new_page, text  # noqa: E402

TITLE = "E2E a11y"


def headline(content, level):
    return {"type": "headline", "props": {"content": content, "title_element": level}}


def paragraph(name):
    return text(f'<p>{name} text with <a href="#{name.lower()}">{name} link</a>.</p>')


def section(*elements, **props):
    return {"type": "section", "props": props, "children": [{"type": "row", "children": [{"type": "column", "children": list(elements)}]}]}


# Content with headings, links, a button and a component that answers to keys.
ACCORDION = {
    "type": "accordion",
    "props": {"show_image": True, "show_link": True, "collapsible": True, "link_text": "Read more", "link_style": "default"},
    "children": [
        {"type": "accordion_item", "props": {"title": "Accordion one", "content": "<p>First answer.</p>"}},
        {"type": "accordion_item", "props": {"title": "Accordion two", "content": "<p>Second answer.</p>"}},
    ],
}
BUTTON = {
    "type": "button",
    "props": {"grid_column_gap": "small", "grid_row_gap": "small"},
    "children": [{"type": "button_item", "props": {"button_style": "default", "content": "Section button", "link": "#button"}}],
}
SECTION = section(headline("Section heading", "h2"), paragraph("Section"), headline("Section part", "h3"), BUTTON)


def page(*middle_and_end):
    middle, end = middle_and_end
    first = section(headline("Page heading", "h1"), paragraph("Before"), headline("Accordion heading", "h2"), middle, paragraph("After"))
    return {"type": "layout", "children": [first, end]}


def old():
    table, key, name = ("#__content", "id", "title") if JOOMLA else ("#__posts", "ID", "post_title")
    return [int(row[0]) for row in database(f"SELECT {key} FROM {table} WHERE {name} LIKE '{TITLE}%'" + ("" if JOOMLA else " AND post_type <> 'revision'"))]


if old():
    drop(*old())
if sys.argv[2] == "make":
    admin = Session("admin")
    admin.open_customizer()
    # Through the plugin's own route, as "Convert to synced element" does: an element, and a whole section.
    element, whole = new_block(admin, f"{TITLE} accordion", ACCORDION), new_block(admin, f"{TITLE} section", SECTION)
    direct = new_page(f"{TITLE} page", whole=page(ACCORDION, SECTION))
    # A converted section leaves a marked section that holds the instance (assets/convert.js).
    synced = new_page(f"{TITLE} page", whole=page(instance(element), section(instance(whole), syncel_wrap=True)))
    print(json.dumps({"direct": address(direct), "synced": address(synced)}))
