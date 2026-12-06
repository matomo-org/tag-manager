<!--
  Matomo - free/libre analytics platform
  @link https://matomo.org
  @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
-->

<template>
  <div class="codeEditor">
    <textarea
      v-if="!isEditorReady"
      ref="fallback"
      class="codeEditor__fallback browser-default"
      :value="modelValue"
      :aria-labelledby="labelledBy"
      :placeholder="placeholder"
      spellcheck="false"
      @input="onFallbackInput($event)"
    ></textarea>
    <div
      ref="container"
      class="codeEditor__editor"
    ></div>
  </div>
</template>

<script lang="ts">
import {
  defineComponent,
  markRaw,
  nextTick,
  PropType,
} from 'vue';
import { translate } from 'CoreHome';
import {
  CodeEditorHandle,
  CodeEditorLanguage,
  CodeEditorVariable,
  loadCodeEditor,
} from './loadCodeEditor';

function getPhrases(): Record<string, string> {
  return {
    Find: translate('TagManager_CodeEditorFind'),
    Replace: translate('TagManager_CodeEditorReplace'),
    next: translate('General_Next'),
    previous: translate('General_Previous'),
    all: translate('General_All'),
    'match case': translate('TagManager_CodeEditorMatchCase'),
    regexp: translate('TagManager_CodeEditorRegexp'),
    'by word': translate('TagManager_CodeEditorByWord'),
    replace: translate('TagManager_CodeEditorReplace'),
    'replace all': translate('TagManager_CodeEditorReplaceAll'),
    close: translate('General_Close'),
    'current match': translate('TagManager_CodeEditorCurrentMatch'),
    'on line': translate('TagManager_CodeEditorDiagnosticOnLine'),
    'replaced $ matches': translate('TagManager_CodeEditorReplacedMatches', '$'),
    'replaced match on line $': translate('TagManager_CodeEditorReplacedMatchOnLine', '$'),
    'Go to line': translate('TagManager_CodeEditorGoToLine'),
    go: translate('TagManager_CodeEditorGo'),
    Diagnostics: translate('TagManager_CodeEditorDiagnostics'),
    'No diagnostics': translate('TagManager_CodeEditorNoDiagnostics'),
    Completions: translate('TagManager_CodeEditorCompletions'),
    'Control character': translate('TagManager_CodeEditorControlCharacter'),
    'Selection deleted': translate('TagManager_CodeEditorSelectionDeleted'),
  };
}

export interface CodeEditorState {
  isEditorReady: boolean;
  isUnmounted: boolean;
  editor: CodeEditorHandle|null;
}

export default defineComponent({
  props: {
    modelValue: {
      type: String,
      default: '',
    },
    language: {
      type: String as PropType<CodeEditorLanguage>,
      required: true,
    },
    labelledBy: String,
    placeholder: String,
    ignoreTemplateVariables: Boolean,
    getVariables: Function as PropType<() => Promise<CodeEditorVariable[]>>,
  },
  emits: ['update:modelValue', 'diagnostics'],
  data(): CodeEditorState {
    return {
      isEditorReady: false,
      isUnmounted: false,
      editor: null,
    };
  },
  mounted() {
    loadCodeEditor().then((factory) => {
      if (this.isUnmounted) {
        return;
      }

      const editor = factory.create(this.$refs.container as HTMLElement, {
        value: this.modelValue || '',
        language: this.language,
        ignoreTemplateVariables: this.ignoreTemplateVariables,
        syntaxErrorMessage: translate('TagManager_CodeEditorPossibleSyntaxError'),
        formatSyntaxErrorMessage: (message: string) => translate(
          'TagManager_CodeEditorPossibleSyntaxErrorDetail',
          message,
        ),
        formatUnknownVariableMessage: (name: string) => translate(
          'TagManager_CodeEditorUnknownVariable',
          name,
        ),
        onDiagnostics: (count: number) => {
          this.$emit('diagnostics', count);
        },
        placeholder: this.placeholder || '',
        phrases: getPhrases(),
        contentAttributes: this.labelledBy ? { 'aria-labelledby': this.labelledBy } : {},
        onChange: (value: string) => {
          this.$emit('update:modelValue', value);
        },
        getVariables: this.getVariables,
      });

      this.editor = markRaw(editor);
      this.isEditorReady = true;
    }).catch(() => {
      // the plain textarea stays in place and keeps working
    });
  },
  beforeUnmount() {
    this.isUnmounted = true;
    if (this.editor) {
      this.editor.destroy();
      this.editor = null;
    }
  },
  watch: {
    modelValue(newValue: string) {
      if (this.editor) {
        this.editor.setValue(newValue || '');
      }
    },
  },
  methods: {
    onFallbackInput(event: Event) {
      this.$emit('update:modelValue', (event.target as HTMLTextAreaElement).value);
    },
    openDiagnostics() {
      if (this.editor) {
        this.editor.openDiagnostics();
      }
    },
    reloadVariables() {
      if (this.editor) {
        this.editor.reloadVariables();
      }
    },
    insertAtCursor(text: string) {
      if (this.editor) {
        this.editor.insertAtCursor(text);
        return;
      }

      const fallback = this.$refs.fallback as HTMLTextAreaElement|undefined;
      if (!fallback) {
        return;
      }

      const { selectionStart, selectionEnd, value } = fallback;
      const cursorPosition = selectionStart + text.length;
      this.$emit('update:modelValue', value.substring(0, selectionStart) + text + value.substring(selectionEnd));

      nextTick(() => {
        fallback.focus();
        fallback.setSelectionRange(cursorPosition, cursorPosition);
      });
    },
  },
});
</script>
