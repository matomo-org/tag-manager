## Changelog

0.2.11

* *Require cookie consent* and *Disable cookies* can now be selected together with *Require consent for data restricted by a compliance policy*, which no longer turns cookies off
* The container pages warn when a version created, or a draft saved, before this change now sets cookies for visitors who have not given consent
* Changing the tags, triggers and variables of a container version other than the draft now requires the capability to use custom templates, as renaming or publishing that version already did
* Adding a variable, or renaming one, to a name that a Custom HTML tag or a Custom JavaScript or Custom Request Processing variable already references now requires the capability to use custom templates, as renaming a referenced variable already did
* A `{{variable}}` in a Custom JavaScript or Custom Request Processing function is now expanded to a reference to the variable instead of a copy of its definition, so the code around it stays exactly as written. Variables whose name contains `{{` or `}}` are no longer expanded in these functions
* Creating a container version, copying a container and restoring a draft now keep variable names and the values of tags, triggers and variables exactly as they are, instead of decoding `%` sequences, `+` and HTML entities in them again or trimming the names. Importing a file no longer decodes `%` sequences and `+` in variable names
* The Custom HTML tag and the Custom JavaScript and Custom Request Processing variables now use a code editor with syntax highlighting, line numbers, search, syntax warnings and variable autocomplete
* When a site has more than one container, Tag Manager now opens the container you last worked in instead of the Manage Containers page
* Added OpenAI Ads, Microsoft Ads UET Conversion, TikTok, Pinterest, Snapchat, X, Reddit and HubSpot tags
* Renamed the Facebook Pixel tag to Meta Ads: Pixel (Facebook & Instagram)
* Fixed a blank entry being added to the Activity Log when an event carried no valid site or entity id
* Fixed the "URI-decode Cookie" option of the Cookie variable having no effect
* Borders now use `@theme-color-border`, as `@theme-color-border-alternative` is deprecated in Matomo 6
* The tags, triggers and variables listed when a trigger or variable cannot be deleted now link to their edit forms
* Fixed the cannot-delete list stopping at 100 references and listing an item more than once, and the trigger or variable list emptying when a deletion is refused
* The Versions list now shows who created and who published each version, the version details show who created it, and the container version API methods return the creator as `created_by` to users with write access. Deleting a user removes their login from the versions they created and the releases they published
* A click or form submit block trigger now only blocks the tag for that click or form submit, and a History Change block trigger until the next history change, instead of until the page is reloaded. All other block triggers still block the tag until the page is reloaded. Published containers change automatically after the update, without publishing a new version. If you use a click or form submit to stop a tag for the rest of the page, for example an opt-out button, use a Custom Event block trigger instead and push that event to the data layer on the click or form submit. If a tag can fire before its block trigger runs, for example when it fires on a click and is blocked by a form submit, set a fire delay on the tag

0.2.10 - 22/06/2026

* Fixed issue where ecommerce object would break when null

0.2.9 - 05/05/2026

*  Updated inline helptexts

0.2.8 - 27/04/2026

*  Updated API documentation


0.2.7 - 02/03/2026

*  Updated API documentation

0.2.6

* Fix changing name of variable causes removing trigger in a tag
* Added possibility to configure set secure cookies for Matomo Tracker
* Added fallback to load JS tracker if bundling the Matomo JS tracker didn't work
* Added new tags
  * VWO (kudos to @MichaelHeerklotz)
  * Emarsys (kuds to @MichaelHeerklotz)
  * Bing (kuds to @Findus23)
  * LiveZilla (kuds to @scysys)
  * ThemeColor (kuds to @Findus23)
  * Drift (kuds to @Findus23)

0.2.5

* Add possibility to bundle Matomo JS tracker with a container

0.2.4

* Add support for Click and Form Element Match CSS Selector 
* Fix trigger update button does not become active after removing a condition
* Added new tags
  * bugsnag (kudos to @Findus23)

0.2.3

* Link to Manage Tags page in top menu when user has only view access to prevent seeing Log in screen

0.2.2

* Fix a Matomo Tag may track a page view multiple times when the Matomo Tag was used multiple times within a container
* Added new tags
  * AddThis (kudos to @Findus23)
  * Honeybadger (kudos to @Findus23)
  * Raygun (kudos to @Findus23)
  * Shareaholic (kudos to @Findus23)

0.2.1

* Added new tags
  * Zendesk Chat (kudos to @Findus23)
  * Pingdom Real User Monitoring (kudos to @sgiehl)
  * LinkedIn Insight (kudos to @Findus23)
  * Tawk.to (kudos to @Findus23)
  * Sentry.io (kudos to @Findus23)

0.2.0

* Support Matomo's new capability system for a more granular permission system and to improve security. Introduces three new capabilities
 * Tag Manager Write
 * Use Custom Template
 * Publish Live Container
* New API method `TagManager.getAvailableEnvironmentsWithPublishCapability`
* Custom HTML tag supports assigning JavaScript variables, CSS styles and HTML content
* Added Facebook Pixel tag (kudos to @danielmcclure)

0.1.1

* Fixed CustomEventsTrigger may miss an event when pushed before tag manager is loaded
* Improved various wordings and fixed some typos
* Translation updates
* Added possibility to specify position of custom html tag
* Anonymize the visitor's IP address in Google Analytics
* Added possibility to configure different storage and web directory for container files

0.1.0

* Initial beta release
