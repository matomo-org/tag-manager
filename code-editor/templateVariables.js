/*!
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { StateEffect, StateField } from '@codemirror/state';
import {
  Decoration,
  MatchDecorator,
  ViewPlugin,
  hoverTooltip,
} from '@codemirror/view';
import { isKnownVariableName } from './variableNames';

const TEMPLATE_VARIABLE_PATTERN = /\{\{([^{}\n]*)\}\}/g;

const setKnownVariables = StateEffect.define();

export const knownVariablesField = StateField.define({
  create() {
    return null;
  },
  update(value, transaction) {
    let knownVariables = value;
    transaction.effects.forEach((effect) => {
      if (effect.is(setKnownVariables)) {
        knownVariables = effect.value;
      }
    });
    return knownVariables;
  },
});

const variableMark = Decoration.mark({ class: 'codeEditor__tokenTemplateVariable' });
const unknownVariableMark = Decoration.mark({
  class: 'codeEditor__tokenTemplateVariable codeEditor__tokenTemplateVariable--unknown',
});

const latestVariableRequests = new WeakMap();

export function loadKnownVariables(view, getVariables, isCancelled) {
  const request = getVariables();
  latestVariableRequests.set(view, request);

  request.then((variables) => {
    if (isCancelled() || latestVariableRequests.get(view) !== request) {
      return;
    }
    view.dispatch({
      effects: setKnownVariables.of(new Set(variables.map((variable) => variable.id))),
    });
  }, () => undefined);
}

export function getKnownVariables(state) {
  return state.field(knownVariablesField, false) || null;
}

function isUnknownVariable(state, name, isExactMatch) {
  return !isKnownVariableName(getKnownVariables(state), name, isExactMatch);
}

function createVariableHighlighter(getVariables, isExactMatch) {
  const variableDecorator = new MatchDecorator({
    regexp: TEMPLATE_VARIABLE_PATTERN,
    decoration: (match, view) => (
      isUnknownVariable(view.state, match[1], isExactMatch) ? unknownVariableMark : variableMark
    ),
  });

  return ViewPlugin.fromClass(class {
    constructor(view) {
      this.decorations = variableDecorator.createDeco(view);
      this.isDestroyed = false;

      loadKnownVariables(view, getVariables, () => this.isDestroyed);
    }

    update(update) {
      if (update.startState.field(knownVariablesField) !== update.state.field(knownVariablesField)) {
        this.decorations = variableDecorator.createDeco(update.view);
      } else {
        this.decorations = variableDecorator.updateDeco(update, this.decorations);
      }
    }

    destroy() {
      this.isDestroyed = true;
    }
  }, {
    decorations: (plugin) => plugin.decorations,
  });
}

function findVariableAt(state, position) {
  const line = state.doc.lineAt(position);
  TEMPLATE_VARIABLE_PATTERN.lastIndex = 0;
  let match = TEMPLATE_VARIABLE_PATTERN.exec(line.text);
  while (match) {
    const from = line.from + match.index;
    const to = from + match[0].length;
    if (position >= from && position <= to) {
      TEMPLATE_VARIABLE_PATTERN.lastIndex = 0;
      return { from, to, name: match[1] };
    }
    match = TEMPLATE_VARIABLE_PATTERN.exec(line.text);
  }
  TEMPLATE_VARIABLE_PATTERN.lastIndex = 0;
  return null;
}

function createUnknownVariableTooltip(formatMessage, isExactMatch) {
  return hoverTooltip((view, position) => {
    const variable = findVariableAt(view.state, position);
    if (!variable || !isUnknownVariable(view.state, variable.name, isExactMatch)) {
      return null;
    }
    return {
      pos: variable.from,
      end: variable.to,
      above: true,
      create() {
        const dom = document.createElement('div');
        dom.className = 'codeEditor__variableTooltip';
        dom.textContent = formatMessage(variable.name.trim());
        return { dom };
      },
    };
  });
}

export function templateVariables(getVariables, formatUnknownVariableMessage, isExactMatch) {
  return [
    knownVariablesField,
    createVariableHighlighter(getVariables, isExactMatch),
    createUnknownVariableTooltip(formatUnknownVariableMessage, isExactMatch),
  ];
}
