---
name: metro-ai
description: Build charts, dashboards and web pages on the Joomla site "TestJoomla" with the metro-ai MCP server (Metro Enterprise Charts and Metro Page Builder). Use it when asked for a chart, a dataset, a dashboard, a page or a template on that site, to list add-ons, chart types, databases or tables, or to explain a Metro feature.
---

# Metro AI (TestJoomla)

The metro-ai MCP server (https://localhost/joomla/api/index.php/v1/metroai/mcp, Metro AI Agent 1.19.0) works on the site as the person whose API token it carries, with their Joomla permissions. Everything it makes is saved UNPUBLISHED; after saving, ask the person whether to publish it, and publish (metro_publish) only on a clear yes.

## Always

- Work only through the metro-ai tools. Never call the site's address yourself or write scripts that do.
- Use only names the tools return. A page shows a CHART alias (list_charts, create_chart), never a dataset alias.
- The tools show table structure, never rows. Ask the person for example values if you need them.
- Before building a lot (more than about five charts, or a whole page), show a short plan and wait for OK.
- After saving, give the person the preview_url and edit_url the tool returned.

## A chart from a table

1. charts_brief part read_me.
2. list_connections, list_tables, describe_table - or recommend_charts for ready suggestions.
3. create_dataset with a suggestion's builder (or build_query, then test_dataset), then create_chart with its spec and the dataset alias it returned.
4. list_chart_types explains which type suits what.

## A page or template

1. For an article: article_brief, then article_categories; pictures with article_image (or article_upload_link); article_save; ask before article_publish.
1. metro_brief parts read_me, shape, layout, playbook; metro_list_addons to choose add-ons; metro_brief part blocks with block=<type> for each one used.
2. From a named template: tell the person its sections and add-ons (metro_get_template outline), ask which to keep and what to add (offer the section list; metro_list_addons if they want every add-on), then metro_copy_template (it keeps every element, setting and the CSS), metro_get_page, and change only what was agreed with metro_update. Otherwise look at a template or two (metro_get_template with outline) for rhythm.
   Style it fully: gradients, overlays, shadows, hover and entrance motion (metro_brief parts styling, motion), and custom_css for what settings cannot do.
3. A page or website gets Metro's full range (header, hero, features, image and text, counters, testimonials, call to action, footer); a dashboard is charts with headings.
4. metro_save (as template or page), fix any problems it lists with metro_update, then metro_preview.

## Build locally, approve, then upload

1. Keep the page as page.json (the tree) and page.css in the project, pictures in images/.
2. metro_render_preview renders them to HTML without saving: write it to preview.html (point picture src at your local files with file:/// addresses) and open it for the person.
3. Change and render again until they approve. Nothing touches the site until then.
4. On OK: metro_save (tree and CSS), metro_image_plan, metro_upload_link (one curl per picture, with the token from the METRO_AI_TOKEN environment variable - never print it), then check missing_pictures.

## Explaining

read_docs searches the Metro and Charts user guides; give the person the read_at link.

## Your freedom

- Choose the layout, the order of sections and which add-ons tell the story - from metro_list_addons, by what each is for.
- Choose colours, gradients, overlays, shadows, rounded corners, spacing and type (one heading face, one body face), keeping the contrast rule.
- Write custom CSS for what settings cannot do (text gradients, glass cards, layered backgrounds, hover states) - page custom_css or a node's css with &.
- Choose motion: entrance effects on sections, hover effects on cards, an animated background on a hero - with restraint.
- Write all the words, and plan the pictures (what each shows, its size, a prompt to make it).

## Your boundaries

- Only block types and setting keys the brief lists; setting values must be its keys exactly.
- No JavaScript, no html block, no @import or off-site url(), no base64 pictures; CSS stays on the page (no site-wide or template CSS).
- Never below the contrast rule; never text on a background of the same hue or lightness.
- Pictures only .webp/.jpg/.png/.gif in the page's folder under images/metropagebuilder/; no real brands' logos, no real people's faces.
- Save unpublished and publish only when the person says so; change only the page you are working on - never other pages, templates, menus or settings. From a template: copy it, keep its elements and CSS, change only what was asked.
- The footer's copyright line stays exactly as the brief gives it.

## Design rules

- CONTRAST: text must stand out from what is behind it - at least 4.5:1 for body text and 3:1 for large headings and numbers. Never a colour on a background of the same hue or lightness (purple text on blue, grey on grey). Dark backgrounds take light text, light backgrounds dark text.
- A dark section (colour or gradient) must set its text colour - the "color" setting on the section - or the template's dark text lands on it.
- Text over a picture needs an overlay of 50-80 (a gradient overlay for photographs) so it reads on every part of the picture.
- Buttons and links follow the same contrast rule against their own background.
- One accent colour plus neutrals; one heading face and one body face at most.
- Column widths in a row add up to 12 (pick from metro_brief part layout -> rows); at most six columns; every image in a row has the same ratio.
- WIDTH: a boxed section holds about 1100px of content; full_width runs edge to edge, and inner_width "read" keeps the words boxed on a full-width background. Anything laid out across (a horizontal timeline, a strip of cards) must fit its column - entries x their width - or use full width, run it vertically, or leave the width at its default.
- OVERLAYS: use the overlay settings on a section, row or column first; a CSS overlay (a pattern, a glow) goes on the node's ::after through its class, with the content lifted above it - metro_brief part layout -> overlays.
- Use some motion (entrance on sections, hover on cards) - never on every block.
- Setting values must be the KEYS the brief lists - anything else is dropped silently.

Every metro_save, metro_update and metro_render_preview returns design_check: fix every problem before saying a page is done.

## Text and pictures

Write real, specific text for every heading, paragraph and button - never lorem ipsum. Put pictures in ONE folder for the page or site, images/metropagebuilder/<name-slug>/, named for what they show. Picture files: .webp (best for photos), .jpg/.jpeg, .png (only for flat graphics that need transparency) or .gif - never .svg, .avif or others. Each at most 1024 KB (bigger ones are compressed and made smaller to fit). Paths: images/metropagebuilder/<page-folder>/<name>.<ext>, lower case, names that say what they show. After saving, record them with metro_image_plan, make them with generate_image when it is offered, or, if you made them yourself and can run commands, send them through metro_upload_link (one curl per file, with the token from the METRO_AI_TOKEN environment variable - never print it); else give the person the pictures_screen link. Check with metro_images that none is missing.

When the person wants something built but has not said much, call the guided_build tool and ask its questions one at a time (the metro-ai-guided-build skill and the guided_build prompt say the same).

The server also offers ready-made prompts (guided_build, explore_data, chart_from_table, dashboard_page, landing_page, restyle_template).
