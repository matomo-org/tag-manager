<!--
  Matomo - free/libre analytics platform
  @link https://matomo.org
  @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
-->

<template>
  <div
    :id="name"
    class="fieldCodeEditor"
  >
    <div class="fieldCodeEditor__header">
      <label
        :id="labelId"
        class="fieldCodeEditor__label"
        v-html="$sanitize(title || '')"
      ></label>
      <span
        class="fieldCodeEditor__syntaxStatusSlot"
        aria-live="polite"
      >
        <button
          v-if="syntaxStatus === 'warning'"
          type="button"
          class="fieldCodeEditor__syntaxStatus fieldCodeEditor__syntaxStatus--warning"
          @click="openDiagnostics()"
        >
          <span
            class="icon-warning"
            aria-hidden="true"
          ></span>
          {{ translate('TagManager_CodeEditorSyntaxWarnings') }}
        </button>
        <span
          v-else-if="syntaxStatus === 'valid'"
          class="fieldCodeEditor__syntaxStatus fieldCodeEditor__syntaxStatus--valid"
        >
          <span
            class="icon-ok"
            aria-hidden="true"
          ></span>
          {{ translate('TagManager_CodeEditorSyntaxValid') }}
        </span>
      </span>
    </div>
    <div class="fieldCodeEditor__content">
      <div class="fieldCodeEditor__editor">
        <CodeEditor
          ref="editor"
          :model-value="modelValue"
          :language="language"
          :labelled-by="labelId"
          :placeholder="uiControlAttributes?.placeholder"
          :ignore-template-variables="canSelectVariable"
          :get-variables="variableLoader"
          @update:model-value="$emit('update:modelValue', $event)"
          @diagnostics="diagnosticCount = $event"
        />
      </div>
      <div
        v-if="canSelectVariable"
        class="fieldCodeEditor__actionList"
      >
        <button
          type="button"
          class="fieldCodeEditor__actionButton"
          :title="translate('TagManager_ChooseVariable')"
          :aria-label="translate('TagManager_ChooseVariable')"
          @click="selectVariable()"
        >
          <span
            class="icon-code"
            aria-hidden="true"
          ></span>
        </button>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent } from 'vue';
import { MatomoUrl } from 'CoreHome';
import CodeEditor from '../CodeEditor/CodeEditor.vue';
import { CodeEditorLanguage } from '../CodeEditor/loadCodeEditor';
import { createVariableLoader, VariableLoader } from './fetchContainerVariables';
import { ContainerVariableType } from '../types';

interface CodeEditorInstance {
  insertAtCursor(text: string): void;
  openDiagnostics(): void;
  reloadVariables(): void;
}

interface FieldCodeEditorState {
  diagnosticCount: number|null;
}

export default defineComponent({
  props: {
    name: {
      type: String,
      required: true,
    },
    title: String,
    modelValue: String,
    uiControlAttributes: Object,
  },
  inheritAttrs: false,
  emits: ['update:modelValue'],
  components: {
    CodeEditor,
  },
  data(): FieldCodeEditorState {
    return {
      diagnosticCount: null,
    };
  },
  computed: {
    syntaxStatus(): 'valid'|'warning'|null {
      if (this.diagnosticCount === null || !(this.modelValue || '').trim()) {
        return null;
      }
      return this.diagnosticCount > 0 ? 'warning' : 'valid';
    },
    language(): CodeEditorLanguage {
      return this.uiControlAttributes?.language === 'html' ? 'html' : 'javascript';
    },
    canSelectVariable(): boolean {
      return !!(this.uiControlAttributes?.parseVariables
        || this.uiControlAttributes?.templateVariables);
    },
    variableLoader(): VariableLoader|undefined {
      const idContainer = MatomoUrl.parsed.value.idContainer as string|undefined;
      if (!this.canSelectVariable || !idContainer) {
        return undefined;
      }
      return createVariableLoader(idContainer);
    },
    labelId(): string {
      return `${this.name}_label`;
    },
  },
  methods: {
    openDiagnostics() {
      (this.$refs.editor as CodeEditorInstance).openDiagnostics();
    },
    selectVariable() {
      window.tagManagerHelper.selectVariable((variable: ContainerVariableType) => {
        const editor = this.$refs.editor as CodeEditorInstance;
        editor.insertAtCursor(`{{${variable.id}}}`);

        if (this.variableLoader) {
          this.variableLoader.reset();
          editor.reloadVariables();
        }
      });
    },
  },
});
</script>
