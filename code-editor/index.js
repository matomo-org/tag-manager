/*!
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { Annotation, EditorState, Transaction } from '@codemirror/state';
import {
  EditorView,
  drawSelection,
  highlightActiveLineGutter,
  highlightSpecialChars,
  keymap,
  lineNumbers,
  placeholder,
} from '@codemirror/view';
import { defaultKeymap, history, historyKeymap } from '@codemirror/commands';
import {
  HighlightStyle,
  bracketMatching,
  indentOnInput,
  syntaxHighlighting,
} from '@codemirror/language';
import { tags } from '@lezer/highlight';
import { highlightSelectionMatches, search, searchKeymap } from '@codemirror/search';
import {
  linter,
  lintGutter,
  lintKeymap,
  openLintPanel,
} from '@codemirror/lint';
import { autocompletion, completionKeymap } from '@codemirror/autocomplete';
import { html } from '@codemirror/lang-html';
import { javascript } from '@codemirror/lang-javascript';
import { findSyntaxProblems } from './syntaxCheck';
import { getKnownVariables, loadKnownVariables, templateVariables } from './templateVariables';

const OPEN_TEMPLATE_VARIABLE_PATTERN = /\{\{[^{}\n]*/;
const TEMPLATE_VARIABLE_NAME_PATTERN = /^[^{}\n]*$/;

const externalChange = Annotation.define();

// Follows the rules of CodeMirror's defaultHighlightStyle, with theme-token colours (CodeEditor.less)
const highlightStyle = HighlightStyle.define([
  { tag: tags.meta, class: 'codeEditor__token codeEditor__tokenMeta' },
  { tag: tags.keyword, class: 'codeEditor__token codeEditor__tokenKeyword' },
  {
    tag: [tags.atom, tags.bool, tags.url, tags.contentSeparator, tags.labelName],
    class: 'codeEditor__token codeEditor__tokenAtom',
  },
  { tag: [tags.literal, tags.inserted], class: 'codeEditor__token codeEditor__tokenLiteral' },
  { tag: [tags.string, tags.deleted], class: 'codeEditor__token codeEditor__tokenString' },
  { tag: [tags.regexp, tags.escape, tags.special(tags.string)], class: 'codeEditor__token codeEditor__tokenSpecial' },
  { tag: tags.definition(tags.variableName), class: 'codeEditor__token codeEditor__tokenDefinition' },
  { tag: tags.local(tags.variableName), class: 'codeEditor__token codeEditor__tokenAtom' },
  { tag: [tags.typeName, tags.namespace, tags.className], class: 'codeEditor__token codeEditor__tokenType' },
  { tag: [tags.special(tags.variableName), tags.macroName], class: 'codeEditor__token codeEditor__tokenAtom' },
  { tag: tags.definition(tags.propertyName), class: 'codeEditor__token codeEditor__tokenDefinition' },
  { tag: tags.comment, class: 'codeEditor__token codeEditor__tokenComment' },
  { tag: tags.invalid, class: 'codeEditor__token codeEditor__tokenInvalid' },
]);

function getLanguageSupport(language) {
  return language === 'html' ? html() : javascript();
}

function createSyntaxLinter(options) {
  return linter((view) => {
    const problems = findSyntaxProblems(
      view.state,
      options.language,
      !!options.ignoreTemplateVariables,
      getKnownVariables(view.state),
    );
    const diagnostics = problems.map((problem) => ({
      from: problem.from,
      to: problem.to,
      severity: 'warning',
      message: problem.message && options.formatSyntaxErrorMessage
        ? options.formatSyntaxErrorMessage(problem.message)
        : options.syntaxErrorMessage || '',
    }));
    if (options.onDiagnostics) {
      options.onDiagnostics(diagnostics.length);
    }
    return diagnostics;
  }, {
    needsRefresh: (update) => getKnownVariables(update.startState) !== getKnownVariables(update.state),
  });
}

const COMPLETION_INFO_MIN_SPACE = 280;

function getCompletionListInset(view, list) {
  const listElement = view.dom.querySelector('.cm-tooltip-autocomplete ul');
  if (!listElement) {
    return 0;
  }
  const paddingTop = parseFloat(window.getComputedStyle(listElement).paddingTop) || 0;
  return listElement.getBoundingClientRect().top - list.top + paddingTop;
}

function positionCompletionInfo(view, list, option, info, space) {
  const spaceRight = space.right - list.right;
  const spaceLeft = list.left - space.left;
  const side = spaceRight >= COMPLETION_INFO_MIN_SPACE || spaceRight >= spaceLeft ? 'right' : 'left';

  const optionOffset = option.top - list.top - getCompletionListInset(view, list);
  const maxOffset = space.bottom - list.top - info.height;
  const top = Math.max(0, Math.min(optionOffset, maxOffset));

  return { style: `top: ${Math.round(top)}px;`, class: `cm-completionInfo-${side}` };
}

function createVariableCompletionSource(getVariables) {
  return (context) => {
    const match = context.matchBefore(OPEN_TEMPLATE_VARIABLE_PATTERN);
    if (!match) {
      return null;
    }

    return getVariables().then(
      (variables) => createVariableCompletions(context, match, variables),
      () => null,
    );
  };
}

function createVariableCompletions(context, match, variables) {
  if (context.aborted || !variables || !variables.length) {
    return null;
  }

  const hasClosingBraces = context.state.sliceDoc(context.pos, context.pos + 2) === '}}';

  return {
    from: match.from + 2,
    validFor: TEMPLATE_VARIABLE_NAME_PATTERN,
    options: variables.map((variable) => ({
      label: variable.id,
      detail: variable.category || undefined,
      info: variable.description || undefined,
      type: 'variable',
      apply: hasClosingBraces ? variable.id : `${variable.id}}}`,
    })),
  };
}

function create(parent, options) {
  const variableLanguageData = options.getVariables
    ? [{ autocomplete: createVariableCompletionSource(options.getVariables) }]
    : null;
  const extensions = [
    lineNumbers(),
    highlightActiveLineGutter(),
    highlightSpecialChars(),
    history(),
    drawSelection(),
    indentOnInput(),
    syntaxHighlighting(highlightStyle),
    bracketMatching(),
    highlightSelectionMatches(),
    search({ top: true }),
    keymap.of([
      ...defaultKeymap,
      ...searchKeymap,
      ...historyKeymap,
      ...lintKeymap,
      ...completionKeymap,
    ]),
    getLanguageSupport(options.language),
    lintGutter(),
    createSyntaxLinter(options),
    placeholder(options.placeholder || ''),
    EditorState.phrases.of(options.phrases || {}),
    EditorView.contentAttributes.of(options.contentAttributes || {}),
    autocompletion({
      icons: false,
      positionInfo: positionCompletionInfo,
    }),
    variableLanguageData ? EditorState.languageData.of(() => variableLanguageData) : [],
    options.getVariables
      ? templateVariables(
        options.getVariables,
        options.formatUnknownVariableMessage || ((name) => name),
        options.language !== 'html',
      )
      : [],
    EditorView.updateListener.of((update) => {
      if (!update.docChanged || !options.onChange) {
        return;
      }
      if (update.transactions.some((transaction) => transaction.annotation(externalChange))) {
        return;
      }
      options.onChange(update.state.doc.toString());
    }),
  ];

  const view = new EditorView({
    parent,
    state: EditorState.create({
      doc: options.value || '',
      extensions,
    }),
  });

  let isDestroyed = false;

  return {
    getValue() {
      return view.state.doc.toString();
    },
    setValue(value) {
      const newValue = value || '';
      if (newValue === view.state.doc.toString()) {
        return;
      }
      view.dispatch({
        changes: { from: 0, to: view.state.doc.length, insert: newValue },
        annotations: [externalChange.of(true), Transaction.addToHistory.of(false)],
      });
    },
    insertAtCursor(text) {
      view.dispatch(view.state.replaceSelection(text));
      view.focus();
    },
    focus() {
      view.focus();
    },
    openDiagnostics() {
      openLintPanel(view);
    },
    reloadVariables() {
      if (options.getVariables) {
        loadKnownVariables(view, options.getVariables, () => isDestroyed);
      }
    },
    destroy() {
      isDestroyed = true;
      view.destroy();
    },
  };
}

window.TagManagerCodeEditor = {
  create,
  findSyntaxProblems(text, language, ignoreTemplateVariables, knownVariables) {
    const state = EditorState.create({ doc: text, extensions: [getLanguageSupport(language)] });
    return findSyntaxProblems(state, language, !!ignoreTemplateVariables, knownVariables || null);
  },
};
