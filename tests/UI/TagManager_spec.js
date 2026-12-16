/*!
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */
describe("TagManager", function () {
    this.fixture = "Piwik\\Plugins\\TagManager\\tests\\Fixtures\\TagManagerFixture";
    this.optionsOverride = {
        'persist-fixture-data': false
    };

    var generalParamsSite1 = '?idSite=2&period=day&date=2010-01-03',
        generalParamsSite5 = '?idSite=5&period=day&date=2010-01-03',
        urlBase = '&module=TagManager&action=',
        containerEmpty = generalParamsSite1 + urlBase + 'dashboard&idContainer=aaacont3&idSite=2&period=day&date=yesterday',
        containerWithEntries = generalParamsSite1 + urlBase + 'dashboard&idContainer=aaacont1&idSite=2&period=day&date=yesterday';

    var permissions = require("./permissions");
    var form = require("./form");
    var capture = require("./capture");
    var modal = require("./modal");

    before(function () {
        testEnvironment.pluginsToLoad = ['TagManager'];
        testEnvironment.save();
    });

    afterEach(function () {
        permissions.resetUser();
        testEnvironment.testUseMockAuth = 1;
        testEnvironment.save();
    });

    async function createOrUpdateContainer(page)
    {
        await page.click('.editContainer .createButton');
    }

    async function cancelContainer(page)
    {
        await page.click('.editContainer .entityCancel a');
    }

    // Changing the debug URL or disabling preview opens the debug site in a new tab, which takes the
    // foreground. Chrome then throttles the test page, and later tests took minutes instead of seconds.
    async function preventDebugSiteTabs(page)
    {
        await page.evaluate(function () {
            window.open = function () {
                return null;
            };
        });
    }

    var selectorContainerOpen = '.top_controls .tagContainerSelector .dropdown',
        leftMenuContainerItem = '#secondNavBar .navbar .container-menu-item',
        leftMenuContainerDropdown = '#secondNavBar .navbar .tag-manager-left-menu-dropdown .menuDropdown';

    async function getVisibleText(selector)
    {
        return page.evaluate((selector) => {
            return $(selector)
                .filter(':visible')
                .map(function () {
                    return $(this).text().trim().replace(/\s+/g, ' ');
                })
                .get();
        }, selector);
    }

    it('should load the manage containers page', async function () {
        await page.goto(generalParamsSite1 + urlBase + 'manageContainers');
        await capture.page(page, 'manage_containers');
    });

    it('should show websites dropdown without all websites', async function () {
        await page.evaluate(() => $('.top_bar_sites_selector .siteSelector a.title').click());
        pageWrap = await page.$('.top_bar_sites_selector .piwikSelector__dropdown');
        expect(await pageWrap.screenshot()).to.matchImage('websites_dropdown_without_all_websites');
        await page.evaluate(() => $('.top_bar_sites_selector .siteSelector a.title').click());
    });

    it('should show top bar list when no container exists', async function () {
        await page.goto(generalParamsSite5 + urlBase + 'manageContainers');
        await capture.topControls(page, 'top_controls_no_container_exists');
    });

    it('should show a direct container link in the left menu for single container sites', async function () {
        await page.goto('?idSite=3&period=day&date=2010-01-03' + urlBase + 'manageContainers');

        expect(await page.$('#secondNavBar .navbar .tag-manager-left-menu-dropdown')).to.equal(null);

        const containerItems = await page.$$(leftMenuContainerItem);
        expect(containerItems).to.have.length(1);

        const containerText = await getVisibleText(leftMenuContainerItem);
        expect(containerText).to.deep.equal(['Container4']);

        const href = await page.evaluate((selector) => $(selector).attr('href'), leftMenuContainerItem);
        expect(href).to.contain('action=dashboard');
        expect(href).to.contain('idContainer=aaacont4');
    });

    it('should show a container dropdown in the left menu for multi container sites', async function () {
        await page.goto(generalParamsSite1 + urlBase + 'manageContainers');

        expect(await page.$(leftMenuContainerItem)).to.equal(null);
        expect(await page.$(leftMenuContainerDropdown)).to.not.equal(null);

        await page.click(leftMenuContainerDropdown + ' .title');
        await page.waitForTimeout(250);

        const containerTexts = await getVisibleText(leftMenuContainerDropdown + ' .items .item');
        expect(containerTexts).to.include.members([
            'Container1',
            'Container2',
            'Container3',
            'Container with "Quotes"',
        ]);

        const containerHrefs = await page.evaluate((selector) => {
            return $(selector)
                .filter(':visible')
                .map(function () {
                    return $(this).attr('href');
                })
                .get();
        }, leftMenuContainerDropdown + ' .items .item');

        expect(containerHrefs.join(' ')).to.contain('idContainer=aaacont1');
        expect(containerHrefs.join(' ')).to.contain('idContainer=aaacont2');
        expect(containerHrefs.join(' ')).to.contain('idContainer=aaacont3');
        expect(containerHrefs.join(' ')).to.contain('idContainer=aaacont7');
    });

    it('should keep the container context when navigating to manage containers', async function () {
        await page.goto(containerWithEntries);
        await (await page.jQuery('#secondNavBar .item:contains(Manage Containers)')).click();
        await page.waitForNetworkIdle();

        expect(page.url()).to.contain('action=manageContainers');
        expect(page.url()).to.contain('idContainer=aaacont1');

        await page.click(leftMenuContainerDropdown + ' .title');
        await page.waitForTimeout(250);

        const activeContainer = await getVisibleText(leftMenuContainerDropdown + ' .items .item.active');
        expect(activeContainer).to.deep.equal([]);

        const containerTexts = await getVisibleText(leftMenuContainerDropdown + ' .items .item');
        expect(containerTexts).to.include('Container1');
    });

    it('should be able to show install code page for container without content', async function () {
        await page.goto(containerEmpty);
        await (await page.jQuery('#secondNavBar .item:contains(Install Code)')).click();
        await page.waitForNetworkIdle();
        await page.waitForTimeout(250);
        await capture.modal(page, 'install_code_without_content');
    });

    async function openEnablePreviewConfirm() {
        await page.evaluate(function() {
            $('#secondNavBar .item:contains(Preview)').click();
        });
        await page.waitForSelector('.modal.open .enablePreviewConfirm');
        await page.waitForNetworkIdle();
    }

    it('should ask for confirmation before enabling preview', async function () {
        await modal.close(page);
        await openEnablePreviewConfirm();
        await capture.modal(page, 'preview_enable_confirm');
    });

    it('should not enable preview when the confirmation is cancelled', async function () {
        await modal.clickButton(page, 'Cancel');
        await page.waitForSelector('.modal.open', { hidden: true });
        await page.waitForNetworkIdle();

        // Reloading shows whether preview was enabled on the server, not only on this page
        await page.reload();
        await page.waitForNetworkIdle();
        await page.waitForSelector('#secondNavBar');
        expect(await page.$('.previewDebugNotification')).to.equal(null);
    });

    it('should be able to enable preview', async function () {
        await openEnablePreviewConfirm();
        await modal.clickButton(page, 'Confirm');
        await page.waitForNetworkIdle();
        await page.waitForTimeout(250);
        await page.waitForNetworkIdle();
        await capture.page(page, 'preview_enable');
    });

    it('should not expose the preview URL parameters in the notification', async function () {
        const notificationText = await page.evaluate(function () {
            return document.querySelector('#notificationContainer').innerText;
        });
        expect(notificationText).to.not.contain('mtmPreviewMode');
    });

    it('should open the preview mode FAQ link in a new tab', async function () {
        const target = await page.evaluate(function () {
            var link = document.querySelector('#notificationContainer .previewDebugNotification__description a');
            return link && link.getAttribute('target');
        });
        expect(target).to.equal('_blank');
    });

    it('should change debug URL', async function () {
        await preventDebugSiteTabs(page);
        await page.evaluate(function() {
            $('#previewDebugUrl').val('https://example.com');
        });
        await page.evaluate(function() {
            $('[data-debug-site-url]').click();
        });
        await page.waitForNetworkIdle();
        await page.waitForTimeout(250);
        await page.waitForNetworkIdle();
        await capture.page(page, 'change_debug_url');
    });

    it('should show error for invalid debug URL', async function () {
        await page.evaluate(function() {
          $('#previewDebugUrl').val('javascript:alert(123456);//');
        });
        await page.evaluate(function() {
          $('[data-debug-site-url]').click();
        });
        await page.waitForNetworkIdle();
        await page.waitForTimeout(250);
        await page.waitForNetworkIdle();
        await capture.page(page, 'invalid_debug_url');
    });

    it('should be able to disable preview', async function () {
        await preventDebugSiteTabs(page);
        await page.click('#notificationContainer .disablePreviewDebug');
        await page.waitForNetworkIdle();
        await page.waitForSelector('#content .card-content', { visible: true });
        await capture.page(page, 'preview_disable');
    });

    describe('debug event list', function () {
        // The list shows the newest event first; events are numbered from the oldest, starting at 1.
        // Events 2 and 4 fired a tag, so only they stay listed when "Only fired tags" is checked.
        before(async function () {
            await page.goto('?module=TagManager&action=debug');
            await page.waitForSelector('#secondNavBar');
            await page.evaluate(function () {
                for (var i = 1; i <= 5; i++) {
                    window.mtmEvents.push({
                        name: 'Event' + i,
                        tags: (i % 2 === 0) ? [{name: 'Tag' + i, type: 'CustomHtml'}] : [],
                        container: {id: 'aaacont1', versionName: 'v1', tags: [], variables: []},
                    });
                }
            });
            await waitForListedEvents(5);
        });

        async function waitForListedEvents(count) {
            await page.waitForFunction(function (count) {
                return document.querySelectorAll('#secondNavBar li.menuTab a.item').length === count;
            }, {}, count);
        }

        async function getDebugSelection() {
            return page.evaluate(function () {
                // an item hidden by "Only fired tags" has no link, so it cannot show as highlighted
                var active = document.querySelectorAll('#secondNavBar li.menuTab.active > a.item');
                return {
                    activeCount: active.length,
                    activeText: active.length === 1 ? active[0].textContent.trim() : null,
                    heading: document.querySelector('#content h2').textContent.trim(),
                };
            });
        }

        async function clickDebugEvent(eventNumber) {
            await page.evaluate(function (eventNumber) {
                $('#secondNavBar li.menuTab a.item').filter(function () {
                    return $(this).text().trim().indexOf(eventNumber + ': ') === 0;
                }).click();
            }, eventNumber);
            await page.waitForFunction(function (eventNumber) {
                return document.querySelector('#content h2').textContent.trim()
                    .indexOf('Event ' + eventNumber + ': ') === 0;
            }, {}, eventNumber);
        }

        async function setOnlyFiredTags(checked) {
            await page.click('#onlyfiredTags');
            await page.waitForFunction(function (checked) {
                return document.querySelector('#onlyfiredTags').checked === checked;
            }, {}, checked);
            await waitForListedEvents(checked ? 2 : 5);
        }

        function expectSelectedEvent(selection, eventNumber) {
            expect(selection.activeCount).to.equal(1);
            expect(selection.activeText).to.equal(eventNumber + ': Event' + eventNumber);
            expect(selection.heading).to.contain('Event ' + eventNumber + ': Event' + eventNumber + ' ');
        }

        it('should highlight the selected event in the debug event list', async function () {
            expectSelectedEvent(await getDebugSelection(), 1);

            await clickDebugEvent(4);
            expectSelectedEvent(await getDebugSelection(), 4);

            await clickDebugEvent(5);
            expectSelectedEvent(await getDebugSelection(), 5);

            await clickDebugEvent(2);
            expectSelectedEvent(await getDebugSelection(), 2);
        });

        it('should highlight the selected event when only fired tags are shown and after unchecking it', async function () {
            await clickDebugEvent(1);
            expectSelectedEvent(await getDebugSelection(), 1);

            // event 1 fired no tag, so it is hidden: nothing is highlighted, the heading keeps it
            await setOnlyFiredTags(true);
            var selection = await getDebugSelection();
            expect(selection.activeCount).to.equal(0);
            expect(selection.heading).to.contain('Event 1: Event1 ');

            await clickDebugEvent(4);
            expectSelectedEvent(await getDebugSelection(), 4);

            await clickDebugEvent(2);
            expectSelectedEvent(await getDebugSelection(), 2);

            await setOnlyFiredTags(false);
            expectSelectedEvent(await getDebugSelection(), 2);

            await clickDebugEvent(3);
            expectSelectedEvent(await getDebugSelection(), 3);
        });
    });

    it('should be able to show install code page for container with content', async function () {
        await page.goto(containerWithEntries);
        await (await page.jQuery('#secondNavBar .item:contains(Install Code)')).click();
        await page.waitForTimeout(250);
        await capture.modal(page, 'install_code_with_content');
    });

    it('should be able to copy mtm tracking code', async function () {
        await page.allowClipboard();
        await page.click('.copyToClipboardSpan');
        const clipboardText = await page.evaluate(() => navigator.clipboard.readText());
        const expectedText = `<!-- Matomo Tag Manager -->
<script>
  var _mtm = window._mtm = window._mtm || [];
  _mtm.push({'mtm.startTime': (new Date().getTime()), 'event': 'mtm.Start'});
  (function() {
    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
    g.async=true; g.src='http://localhost/tests/PHPUnit/proxy/js/container_aaacont1.js'; s.parentNode.insertBefore(g,s);
  })();
</script>
<!-- End Matomo Tag Manager -->`;
        expect(clipboardText).to.equal(expectedText);
    });

    it('should be able to show publish page for container with content', async function () {
        await modal.close(page);
        await page.evaluate(function(){
            $('#secondNavBar .item:contains(Publish)').click();
        });
        await page.waitForNetworkIdle();
        await page.waitForTimeout(500);
        // Tolerate the small, intermittent whole-modal rendering variance under the new headless Chrome.
        await capture.modal(page, 'publish_with_content', 0.005);
    });

    it('should show the manage website screen', async function () {
        const urlToTest = "?module=SitesManager&action=index&idSite=2&period=day&date=yesterday&showaddsite=false";
        await page.goto(urlToTest);
        await capture.page(page, 'manageWebsites')
    });

    it('should show the container detail when delete button is pressed', async function () {
        const pageElement = await page.$('.page');
        await page.evaluate(function(){
          $('.sitesManagerList .card-content:eq(1) .icon-delete').click()
        });
        await page.waitForTimeout(250);
        // Same whole-modal rendering variance as publish_with_content above, but wider: the modal is
        // small (742x537), so the identical content still measured 1.5% and 2.3% different on two runs.
        await capture.modal(page, 'manageWebsitesDeleteAction', 0.03);
    });

    it("should display the MTM settings page", async function () {
        await page.goto('?module=CoreAdminHome&action=generalSettings&idSite=1&period=day&date=yesterday#/TagManager');
        expect(await page.screenshotSelector('#TagManagerPluginSettings')).to.matchImage('settings_page');
    });

    it("should be able to update restrict MTM access setting", async function () {
        await page.evaluate(() => $('select[name="restrictTagManagerAccess"]').click());
        await page.evaluate(() => $('li:nth-child(2)').click());
        await page.evaluate(() => $('#TagManagerPluginSettings .pluginsSettingsSubmit').click());

        // Drive the password modal in-page: native clicks are flaky under the new headless Chrome and
        // the confirm button stays disabled until the password reaches the Vue model.
        await page.waitForSelector('.confirm-password-modal.modal.open input[type=password]', { visible: true });
        await page.evaluate((password) => {
            var input = document.querySelector('.confirm-password-modal.modal.open input[type=password]');
            input.value = password;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }, superUserPassword);
        await page.waitForTimeout(250);
        await page.evaluate(() => $('.confirm-password-modal.modal.open .confirm-password-btn').click());

        await page.waitForNetworkIdle();
        await page.mouse.move(-10, -10);
        expect(await page.screenshotSelector('#TagManagerPluginSettings')).to.matchImage('update_restrict_setting');
    });

    it('should fail to load MTM for view user', async function () {
        permissions.setViewUser();
        await page.goto(generalParamsSite1 + urlBase + 'manageContainers');
        const bodyElement = await page.$('body');
      expect(await bodyElement.screenshot()).to.matchImage('view_access_restricted');
    });

    it('should show MTM on tracking code page when user access is not restricted', async function () {
        await page.goto("?idSite=1&module=CoreAdminHome&action=trackingCodeGenerator");
        await page.waitForNetworkIdle();

        expect(await page.screenshotSelector('div.pageWrap')).to.matchImage('tracking_code_normal');
    });

    it('should hide MTM from tracking code page when user access is restricted', async function () {
        permissions.setViewUser();
        await page.goto("?idSite=1&module=CoreAdminHome&action=trackingCodeGenerator");
        await page.waitForNetworkIdle();

        expect(await page.screenshotSelector('div.pageWrap')).to.matchImage('tracking_code_hidden');
    });
});
