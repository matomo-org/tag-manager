/*!
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { flushPromises } from '@vue/test-utils';
import type {
  CodeEditorFactory,
  CodeEditorHandle,
  CodeEditorLanguage,
  CodeEditorOptions,
} from './loadCodeEditor';
import '../../lib/code-editor/code-editor.min.js';

interface SyntaxProblem {
  from: number;
  to: number;
  message: string | null;
}

interface CodeEditorBundle extends CodeEditorFactory {
  findSyntaxProblems(
    text: string,
    language: CodeEditorLanguage,
    ignoreTemplateVariables: boolean,
    knownVariables: Set<string> | null,
  ): SyntaxProblem[];
}

const bundle = window.TagManagerCodeEditor as CodeEditorBundle;

function findProblems(
  text: string,
  language: CodeEditorLanguage,
  knownVariables: string[] | null,
  ignoreTemplateVariables = true,
) {
  return bundle.findSyntaxProblems(
    text,
    language,
    ignoreTemplateVariables,
    knownVariables ? new Set(knownVariables) : null,
  );
}

function positionsOf(problems: SyntaxProblem[]) {
  return problems.map((problem) => problem.from);
}

describe('TagManager/CodeEditor/code-editor bundle', () => {
  describe('findSyntaxProblems', () => {
    describe('template variables in HTML', () => {
      const html = '<script>var a = {{PageUrl}};</script>';

      it('masks a known variable', () => {
        expect(findProblems(html, 'html', ['PageUrl'])).toEqual([]);
      });

      it('reports an unknown variable as script code', () => {
        const code = '<script>var a = {{Missing}};</script>';

        expect(positionsOf(findProblems(code, 'html', ['PageUrl'])))
          .toEqual([code.indexOf('{{Missing}}') + 1]);
      });

      it('masks all variables before the variables are loaded', () => {
        expect(findProblems('<script>var a = {{Missing}};</script>', 'html', null)).toEqual([]);
      });

      it('does not mask variables when the field does not replace them', () => {
        expect(findProblems(html, 'html', ['PageUrl'], false)).toHaveLength(1);
      });

      it('trims the variable name', () => {
        expect(findProblems('<script>var a = {{ PageUrl }};</script>', 'html', ['PageUrl'])).toEqual([]);
      });

      it('does not check variables in attributes as script code', () => {
        expect(findProblems('<div class="{{Missing}}">a</div>', 'html', [])).toEqual([]);
      });
    });

    describe('template variables in JavaScript', () => {
      it('masks a known variable', () => {
        expect(findProblems('function () { return {{PageUrl}}; }', 'javascript', ['PageUrl'])).toEqual([]);
      });

      it('matches the exact variable name', () => {
        const code = 'function () { return {{ PageUrl }}; }';

        expect(positionsOf(findProblems(code, 'javascript', ['PageUrl'])))
          .toEqual([code.indexOf('{{') + 1]);
      });

      it('reports code after the function expression', () => {
        const code = 'function () { return 1; } extra';

        expect(positionsOf(findProblems(code, 'javascript', [])))
          .toEqual([code.indexOf('extra')]);
      });
    });

    describe('script types', () => {
      it('accepts a known variable as a JSON-LD value', () => {
        expect(findProblems(
          '<script type="application/ld+json">{"url": {{PageUrl}}}</script>',
          'html',
          ['PageUrl'],
        )).toEqual([]);
      });

      it('accepts a known variable inside a JSON-LD string', () => {
        expect(findProblems(
          '<script type="application/ld+json">{"url": "{{PageUrl}} page"}</script>',
          'html',
          ['PageUrl'],
        )).toEqual([]);
      });

      it('reports invalid JSON-LD in its script block', () => {
        const code = '<p></p><script type="application/ld+json">{"url": }</script>';
        const problems = findProblems(code, 'html', []);

        expect(problems).toHaveLength(1);
        expect(problems[0].from).toBeGreaterThanOrEqual(code.indexOf('{'));
        expect(problems[0].from).toBeLessThan(code.indexOf('</script>'));
      });

      it('accepts import statements in a module script', () => {
        expect(findProblems('<script type="module">import a from "./a.js";</script>', 'html', [])).toEqual([]);
      });

      it('reports import statements in a classic script', () => {
        const code = '<script>import a from "./a.js";</script>';

        expect(positionsOf(findProblems(code, 'html', []))).toEqual([code.indexOf('import')]);
      });

      it('does not check scripts of other types', () => {
        expect(findProblems('<script type="text/template">{{ a</script>', 'html', [])).toEqual([]);
      });
    });
  });

  describe('variable highlighting', () => {
    let parent: HTMLElement;
    let editor: CodeEditorHandle | null;

    const readVariables = (selector: string) => Array.from(parent.querySelectorAll(selector))
      .map((element) => element.textContent);

    beforeAll(() => {
      Range.prototype.getClientRects = () => [] as unknown as DOMRectList;
      Range.prototype.getBoundingClientRect = () => new DOMRect();
    });

    afterAll(() => {
      delete (Range.prototype as Partial<Range>).getClientRects;
      delete (Range.prototype as Partial<Range>).getBoundingClientRect;
    });

    beforeEach(() => {
      parent = document.createElement('div');
      document.body.appendChild(parent);
      editor = null;
    });

    afterEach(() => {
      editor?.destroy();
      parent.remove();
    });

    function createEditor(language: CodeEditorLanguage) {
      editor = bundle.create(parent, {
        value: '{{PageUrl}} {{ PageUrl }} {{Missing}}',
        language,
        ignoreTemplateVariables: true,
        getVariables: () => Promise.resolve([{ id: 'PageUrl' }]),
      } as CodeEditorOptions);
    }

    it('shows all variables as known before the variables are loaded', () => {
      createEditor('html');

      expect(readVariables('.codeEditor__tokenTemplateVariable'))
        .toEqual(['{{PageUrl}}', '{{ PageUrl }}', '{{Missing}}']);
      expect(readVariables('.codeEditor__tokenTemplateVariable--unknown')).toEqual([]);
    });

    it('marks unknown variables in HTML and trims the name', async () => {
      createEditor('html');
      await flushPromises();

      expect(readVariables('.codeEditor__tokenTemplateVariable--unknown')).toEqual(['{{Missing}}']);
    });

    it('marks unknown variables in JavaScript with the exact name', async () => {
      createEditor('javascript');
      await flushPromises();

      expect(readVariables('.codeEditor__tokenTemplateVariable--unknown'))
        .toEqual(['{{ PageUrl }}', '{{Missing}}']);
    });
  });
});
