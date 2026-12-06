/*!
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { createVariableLoader } from './fetchContainerVariables';

const {
  insertAtCursorMock,
  openDiagnosticsMock,
  reloadVariablesMock,
  resetVariablesMock,
} = vi.hoisted(() => ({
  insertAtCursorMock: vi.fn(),
  openDiagnosticsMock: vi.fn(),
  reloadVariablesMock: vi.fn(),
  resetVariablesMock: vi.fn(),
}));

vi.mock('CoreHome', () => ({
  MatomoUrl: { parsed: { value: { idContainer: 'abc' } } },
  translate: (key: string) => key,
}));

vi.mock('./fetchContainerVariables', () => ({
  createVariableLoader: vi.fn(() => Object.assign(() => Promise.resolve([]), { reset: resetVariablesMock })),
}));

vi.mock('../CodeEditor/CodeEditor.vue', () => ({
  default: defineComponent({
    name: 'CodeEditor',
    props: ['modelValue', 'language', 'labelledBy', 'placeholder', 'ignoreTemplateVariables', 'getVariables'],
    emits: ['update:modelValue', 'diagnostics'],
    methods: {
      insertAtCursor: insertAtCursorMock,
      openDiagnostics: openDiagnosticsMock,
      reloadVariables: reloadVariablesMock,
    },
    render() {
      return h('div');
    },
  }),
}));

import FieldCodeEditor from './FieldCodeEditor.vue';

function mountField(props: Record<string, unknown>) {
  return mount(FieldCodeEditor as any, {
    props: { name: 'customHtml', title: 'Custom HTML', ...props },
    global: {
      mocks: {
        translate: (key: string) => key,
        $sanitize: (value: string) => value,
      },
    },
  });
}

describe('TagManager/Field/FieldCodeEditor', () => {
  beforeEach(() => {
    insertAtCursorMock.mockReset();
    openDiagnosticsMock.mockReset();
    reloadVariablesMock.mockReset();
    resetVariablesMock.mockReset();
    vi.mocked(createVariableLoader).mockClear();
  });

  it('passes the HTML language and the variable options to the editor', () => {
    const wrapper = mountField({
      modelValue: '<div></div>',
      uiControlAttributes: { language: 'html', parseVariables: true },
    });

    const editor = wrapper.findComponent({ name: 'CodeEditor' });
    expect(editor.props()).toMatchObject({
      modelValue: '<div></div>',
      language: 'html',
      labelledBy: 'customHtml_label',
      ignoreTemplateVariables: true,
    });
    expect(editor.props('getVariables')).toBeTypeOf('function');
    expect(createVariableLoader).toHaveBeenCalledWith('abc');
    expect(wrapper.find('.fieldCodeEditor__actionButton').exists()).toBe(true);
  });

  it('turns on the variable options for JavaScript fields with templateVariables', () => {
    const wrapper = mountField({
      uiControlAttributes: { language: 'javascript', templateVariables: true, placeholder: 'e.g.' },
    });

    const editor = wrapper.findComponent({ name: 'CodeEditor' });
    expect(editor.props()).toMatchObject({
      language: 'javascript',
      placeholder: 'e.g.',
      ignoreTemplateVariables: true,
    });
    expect(wrapper.find('.fieldCodeEditor__actionButton').exists()).toBe(true);
  });

  it('does not show the variable options when the field does not support variables', () => {
    const wrapper = mountField({ uiControlAttributes: {} });

    const editor = wrapper.findComponent({ name: 'CodeEditor' });
    expect(editor.props('language')).toBe('javascript');
    expect(editor.props('ignoreTemplateVariables')).toBe(false);
    expect(editor.props('getVariables')).toBeUndefined();
    expect(createVariableLoader).not.toHaveBeenCalled();
    expect(wrapper.find('.fieldCodeEditor__actionButton').exists()).toBe(false);
  });

  it('inserts the selected variable at the cursor', async () => {
    window.tagManagerHelper = {
      selectVariable: vi.fn((callback: (variable: { id: string }) => void) => {
        callback({ id: 'PageUrl' });
      }),
    } as unknown as typeof window.tagManagerHelper;
    const wrapper = mountField({ uiControlAttributes: { language: 'html', parseVariables: true } });

    await wrapper.find('.fieldCodeEditor__actionButton').trigger('click');

    expect(insertAtCursorMock).toHaveBeenCalledWith('{{PageUrl}}');
  });

  it('loads the variables again after a variable is selected, as the dialog can create one', async () => {
    window.tagManagerHelper = {
      selectVariable: vi.fn((callback: (variable: { id: string }) => void) => {
        callback({ id: 'NewVariable' });
      }),
    } as unknown as typeof window.tagManagerHelper;
    const wrapper = mountField({ uiControlAttributes: { language: 'javascript', templateVariables: true } });

    await wrapper.find('.fieldCodeEditor__actionButton').trigger('click');

    expect(resetVariablesMock).toHaveBeenCalledTimes(1);
    expect(reloadVariablesMock).toHaveBeenCalledTimes(1);
    expect(resetVariablesMock.mock.invocationCallOrder[0]).toBeLessThan(reloadVariablesMock.mock.invocationCallOrder[0]);
  });

  it('shows the syntax status from the editor diagnostics', async () => {
    const wrapper = mountField({
      modelValue: '<div>',
      uiControlAttributes: { language: 'html' },
    });
    const editor = wrapper.findComponent({ name: 'CodeEditor' });

    expect(wrapper.find('.fieldCodeEditor__syntaxStatus').exists()).toBe(false);

    editor.vm.$emit('diagnostics', 0);
    await wrapper.vm.$nextTick();
    expect(wrapper.find('.fieldCodeEditor__syntaxStatus--valid').exists()).toBe(true);

    editor.vm.$emit('diagnostics', 2);
    await wrapper.vm.$nextTick();
    await wrapper.find('.fieldCodeEditor__syntaxStatus--warning').trigger('click');
    expect(openDiagnosticsMock).toHaveBeenCalledTimes(1);
  });
});
