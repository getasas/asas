# Third-party notices

Asas ships work by others. Each keeps its own licence and copyright notice. The notices of the packages below are in the file named in the last column, inside the package's own folder.

## PHP packages in `engine/vendor`

| Package | Version | Licence | Licence text |
|---|---|---|---|
| laravel/prompts | v0.3.29 | MIT | `engine/vendor/laravel/prompts/LICENSE.md` |
| psr/container | 2.0.2 | MIT | `engine/vendor/psr/container/LICENSE` |
| symfony/console | v7.4.24 | MIT | `engine/vendor/symfony/console/LICENSE` |
| symfony/deprecation-contracts | v3.8.1 | MIT | `engine/vendor/symfony/deprecation-contracts/LICENSE` |
| symfony/polyfill-ctype | v1.37.0 | MIT | `engine/vendor/symfony/polyfill-ctype/LICENSE` |
| symfony/polyfill-intl-grapheme | v1.44.1 | MIT | `engine/vendor/symfony/polyfill-intl-grapheme/LICENSE` |
| symfony/polyfill-intl-normalizer | v1.43.0 | MIT | `engine/vendor/symfony/polyfill-intl-normalizer/LICENSE` |
| symfony/polyfill-mbstring | v1.44.1 | MIT | `engine/vendor/symfony/polyfill-mbstring/LICENSE` |
| symfony/process | v7.4.26 | MIT | `engine/vendor/symfony/process/LICENSE` |
| symfony/service-contracts | v3.8.1 | MIT | `engine/vendor/symfony/service-contracts/LICENSE` |
| symfony/string | v7.4.25 | MIT | `engine/vendor/symfony/string/LICENSE` |

## Other work inside Asas

Each licence text below is copied from the licence file of the package itself.

### The web page: Vue (`web/app.js`)

The page opened by `asas ui` is built from source with Vite. The built file contains **Vue 3.5.47** and the packages it is made of (`@vue/runtime-dom`, `@vue/runtime-core`, `@vue/reactivity`, `@vue/shared`). They all carry this licence. It is the only package bundled in `web/app.js`.

```
The MIT License (MIT)

Copyright (c) 2018-present, Yuxi (Evan) You

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

### The project template: Laravel (`template/`)

The Laravel backend that Asas writes into a new project starts from the Laravel application skeleton, which has the same licence as the Laravel framework. The error pages in `template/backend/resources/views/errors/` come from the framework. Composer installs Laravel and the other packages into the new project: they are not shipped in Asas, and each keeps its own licence.

```
The MIT License (MIT)

Copyright (c) Taylor Otwell

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

### The identity module: JWT configuration (`modules-optional/identity/files/config/jwt.php`)

This configuration file is the one that comes with the `tymon/jwt-auth` package, changed for the module. Its header names the author. The package is installed by Composer in a project that picks the identity module; its licence is:

```
The MIT License (MIT)

Copyright (c) Sean Tymon

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

### The error pages: normalize.css 8.0.1 (`template/backend/resources/views/errors/minimal.blade.php`)

The style block of the error page starts with **normalize.css v8.0.1** by Nicolas Gallagher and Jonathan Neal (MIT licence, https://github.com/necolas/normalize.css), as the Laravel framework ships it: the comment in the file says so. The MIT licence text is the same as the one above, with the copyright line "Copyright (c) Nicolas Gallagher and Jonathan Neal". That line is the one in the project's own LICENSE.md.


## Claude skills written from public work (`template/.claude/skills/`)

The skills below are written for Asas, in our own words, from public skills of the same name or topic. Each carries a "Based on" line at its end. None of them is a copy of a source file, but each follows its source's subject and structure, so the authors are credited and their licences are given here in full, copied from the licence file of each repository (fetched 2026-12-16).

| Asas skill | Based on | Author | Source |
|---|---|---|---|
| `laravel-patterns` | `laravel-patterns`; `laravel-best-practices` | Affaan Mustafa (ECC); Asyraf Hussin (agent-skills) | https://github.com/affaan-m/ECC ; https://github.com/AsyrafHussin/agent-skills |
| `laravel-security` | `laravel-security`; `laravel-owasp-security` | Affaan Mustafa; Asyraf Hussin | the same two |
| `laravel-testing` | `laravel-tdd`; `laravel-testing`; `testing-best-practices` | Affaan Mustafa; Asyraf Hussin; Laravel Boost (Taylor Otwell) | the same two and https://github.com/laravel/boost |
| `laravel-verification` | `laravel-verification` | Affaan Mustafa | https://github.com/affaan-m/ECC |
| `clean-code` | `clean-code-principles`; `code-slop` | Asyraf Hussin | https://github.com/AsyrafHussin/agent-skills |
| `technical-debt` | `technical-debt` | Asyraf Hussin | https://github.com/AsyrafHussin/agent-skills |
| `infer-conventions` | `infer-conventions` | Laravel Boost (Taylor Otwell) | https://github.com/laravel/boost |
| `test-guard` | `test-guard` | Ahmed Nagdy (guard-skills) | https://github.com/amElnagdy/guard-skills |
| `llm-council` | `llm-council` skill | Ole Lehmann | https://github.com/tenfoldmarc/llm-council-skill |

"ECC" is the repository `affaan-m/ECC` by Affaan Mustafa, a collection of agent skills and settings. Asyraf Hussin's collection carries some skills whose own header names another author ("Laravel Community", "agent-skills"); the licence file of the collection covers them.

### ECC: Affaan Mustafa

```
MIT License

Copyright (c) 2026 Affaan Mustafa

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

### agent-skills: Asyraf Hussin

```
MIT License

Copyright (c) 2026 Asyraf Hussin

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

### Laravel Boost: Taylor Otwell

```
The MIT License (MIT)

Copyright (c) Taylor Otwell

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

### guard-skills: Ahmed Nagdy

```
MIT License

Copyright (c) 2026 Ahmed Nagdy

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

### llm-council skill: Ole Lehmann

The repository https://github.com/tenfoldmarc/llm-council-skill has no licence file. Its README says, under "License": "MIT — do whatever you want with it." It names no copyright holder; the README credits the skill to Ole Lehmann. We rely on that statement and credit him. Another repository, https://github.com/aiwithremy/claude-skills-llm-council, publishes the same skill text and says it was built by Ole Lehmann; it states no licence.

The skill follows the method of Andrej Karpathy's LLM Council (https://github.com/karpathy/llm-council: several models answer, review each other anonymously, and a chairman writes the final answer). That repository states no licence. Asas takes the idea only and uses none of its code.
