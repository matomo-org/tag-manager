/*!
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { AjaxHelper } from 'CoreHome';
import { createVariableLoader, fetchContainerVariables } from './fetchContainerVariables';

vi.mock('CoreHome', () => ({
  AjaxHelper: { fetch: vi.fn() },
}));

const fetchMock = vi.mocked(AjaxHelper.fetch);

function mockApiResponses() {
  fetchMock.mockImplementation((params: Record<string, unknown>) => {
    if (params.method === 'TagManager.getContainer') {
      return Promise.resolve({ draft: { idcontainerversion: 7 } });
    }
    return Promise.resolve([
      {
        name: 'Page Variables',
        types: [
          { id: 'PageUrl', category: 'Page Variables', description: 'The page URL' },
          { id: 'PageTitle', category: 'Page Variables', description: 'The page title' },
        ],
      },
      {
        name: 'Custom',
        types: [{ id: 'MyVariable', category: 'Custom', description: '' }],
      },
    ]);
  });
}

describe('TagManager/Field/fetchContainerVariables', () => {
  beforeEach(() => {
    fetchMock.mockReset();
  });

  it('loads the variables of the draft version as one list', async () => {
    mockApiResponses();

    await expect(fetchContainerVariables('abc')).resolves.toEqual([
      { id: 'PageUrl', category: 'Page Variables', description: 'The page URL' },
      { id: 'PageTitle', category: 'Page Variables', description: 'The page title' },
      { id: 'MyVariable', category: 'Custom', description: '' },
    ]);

    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(fetchMock.mock.calls[1][0]).toMatchObject({
      method: 'TagManager.getAvailableContainerVariables',
      idContainer: 'abc',
      idContainerVersion: 7,
    });
    expect(fetchMock.mock.calls[1][1]).toEqual({ createErrorNotification: false });
  });

  it('loads the variables one time for each loader', async () => {
    mockApiResponses();
    const loadVariables = createVariableLoader('abc');

    const first = await loadVariables();
    const second = await loadVariables();

    expect(second).toBe(first);
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('loads the variables again after a reset', async () => {
    mockApiResponses();
    const loadVariables = createVariableLoader('abc');

    const first = await loadVariables();
    loadVariables.reset();
    const second = await loadVariables();

    expect(second).not.toBe(first);
    expect(fetchMock).toHaveBeenCalledTimes(4);
  });

  it('loads the variables again after a failure', async () => {
    fetchMock.mockRejectedValueOnce(new Error('network'));
    const loadVariables = createVariableLoader('abc');

    await expect(loadVariables()).rejects.toThrow('network');

    mockApiResponses();
    await expect(loadVariables()).resolves.toHaveLength(3);
    expect(fetchMock).toHaveBeenCalledTimes(3);
  });
});
