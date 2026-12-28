// Sprachen, die in einem Server-Forum vorkommen. Schlüssel = Wert in [code=…]
import bash from 'highlight.js/lib/languages/bash';
import ini from 'highlight.js/lib/languages/ini';
import nginx from 'highlight.js/lib/languages/nginx';
import apache from 'highlight.js/lib/languages/apache';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import json from 'highlight.js/lib/languages/json';
import yaml from 'highlight.js/lib/languages/yaml';
import xml from 'highlight.js/lib/languages/xml';
import css from 'highlight.js/lib/languages/css';
import javascript from 'highlight.js/lib/languages/javascript';
import diff from 'highlight.js/lib/languages/diff';
import accesslog from 'highlight.js/lib/languages/accesslog';

export const grammars = { bash, ini, nginx, apache, php, python, sql, json, yaml, xml, css, javascript, diff, accesslog };
export const labels = {
	bash: 'Bash / Shell', ini: 'INI / Conf', nginx: 'nginx', apache: 'Apache', php: 'PHP', python: 'Python', sql: 'SQL', json: 'JSON',
	yaml: 'YAML', xml: 'HTML / XML', css: 'CSS', javascript: 'JavaScript', diff: 'Diff', accesslog: 'Access-Log',
};
