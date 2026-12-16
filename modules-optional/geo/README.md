# Geo (places)

One folder per level. Each level is a module of its own, so a project gets only the levels it picks.

| Folder | Module name | Level | Example (Saudi Arabia) | Needs |
|---|---|---|---|---|
| `country/` | `geo` | country | Saudi Arabia | - |
| `region/` | `geo-region` | region | Riyadh Region / Makkah Region | `geo` |
| `city/` | `geo-city` | city | Riyadh, Jeddah | `geo` |
| `district/` | `geo-district` | district | Al Olaya / Al Hamra | `geo-city` |

Usual set: country, city, district. Details are in each folder's README (country/README.md for the rules that apply to all levels).
