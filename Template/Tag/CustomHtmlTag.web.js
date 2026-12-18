/*
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

(function () {

    /*!
    * secure-filters from https://github.com/salesforce/secure-filters/blob/master/lib/secure-filters.js
    * license: BSD-3-Clause https://github.com/salesforce/secure-filters/blob/master/LICENSE.txt
    * */
    function convertControlCharacters(str) {
        return String(str).replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/g, ' ');
    };
    var secureFilters = {};
    secureFilters.css = function(val) {
        var str = String(val);
        str = convertControlCharacters(str);
        return str.replace(/[^a-zA-Z0-9\uD800-\uDFFF]/g, function(match) {
            var code = match.charCodeAt(0);
            if (code === 0) {
                return '\\fffd '; // REPLACEMENT CHARACTER U+FFFD
            } else {
                var hex = code.toString(16).toLowerCase();
                return '\\'+hex+' ';
            }
        });
    };
    secureFilters.html = function(val) {
        var str = String(val);
        str = convertControlCharacters(str);
        return str.replace(/[^\t\n\v\f\r ,\.0-9A-Z_a-z\-\u00A0-\uFFFF]/g, function(match) {
            var code = match.charCodeAt(0);
            switch(code) {
                // folks expect these "nice" entities:
                case 0x22:
                    return '&quot;';
                case 0x26:
                    return '&amp;';
                case 0x3C:
                    return '&lt;';
                case 0x3E:
                    return '&gt;';

                default:
                    // optimize for size:
                    if (code < 100) {
                        var dec = code.toString(10);
                        return '&#'+dec+';';
                    } else {
                        // XXX: this doesn't produce strictly valid entities for code-points
                        // requiring a UTF-16 surrogate pair. However, browsers are generally
                        // tolerant of this. Surrogate pairs are currently in the whitelist
                        // defined via HTML_NOT_WHITELISTED.
                        var hex = code.toString(16).toUpperCase();
                        return '&#x'+hex+';';
                    }
            }
        });
    };
    secureFilters.style = function(val) {
        return secureFilters.html(secureFilters.css(val));
    };
    secureFilters.uri = function(val) {
        // encodeURIComponent() is well-standardized across browsers and it handles
        // UTF-8 natively.  It will not encode "~!*()'", so need to replace those here.
        // encodeURIComponent also won't encode ".-_", but those are known-safe.
        //
        // IE does not always encode '"' to '%27':
        // http://blog.imperva.com/2012/01/ie-bug-exposes-its-users-to-xss-attacks-.html
        var QUOT = /\x22/g; // "
        var APOS = /\x27/g; // '
        var AST = /\*/g;
        var TILDE = /~/g;
        var BANG = /!/g;
        var LPAREN = /\(/g;
        var RPAREN = /\)/g;
        var encode = encodeURI(String(val));
        // modification by matomo: we use encodeURI instead of encodeURIComponent as we are currently not detecting
        // whether we are escaping a variable as part of a uri or the full uri
        return encode
            .replace(BANG, '%21')
            .replace(QUOT, '%27')
            .replace(APOS, '%27')
            .replace(LPAREN, '%28')
            .replace(RPAREN, '%29')
            .replace(AST, '%2A')
            .replace(TILDE, '%7E');
    };
    /*! end secure filters */

    return function (parameters, TagManager) {

        function moveChildrenToArray(element)
        {
            var children = [];
            var j = 0;
            while (j in element.childNodes && element.childNodes.length) {
                children.push(element.removeChild(element.childNodes[j]));
            }
            return children;
        }

        function cloneScript(element) {
            var newScript = parameters.document.createElement('script');

            var src = TagManager.dom.getElementAttribute(element, 'src');
            if (src) {
                newScript.setAttribute('src', src);
            } else {
                newScript.text = element.text || element.textContent || element.innerHTML || '';
            }

            if (element.hasAttribute('id')) {
                newScript.setAttribute('id', element.getAttribute('id'));
            }
            if (element.hasAttribute('charset')) {
                newScript.setAttribute('charset', element.getAttribute('charset'));
            }
            if (element.hasAttribute('defer')) {
                newScript.setAttribute('defer', element.getAttribute('defer'));
            }
            if (element.hasAttribute('async')) {
                newScript.setAttribute('async',element.getAttribute('async'));
            }
            if (element.hasAttribute('onload')) {
                newScript.setAttribute('onload', element.getAttribute('onload'));
            }
            if (element.hasAttribute('type')) {
                newScript.setAttribute('type', element.getAttribute('type'));
            }

            // If this script is executing using a nonce, set the nonce on its children too.
            var scriptWithNonce = TagManager.dom.bySelector('script[nonce]');
            if (scriptWithNonce.length && scriptWithNonce[0]) {
                scriptWithNonce = scriptWithNonce[0]; // Grab the first element.
                // Try using the attribute first for compatibility, then go to the property.
                var nonceAttr = TagManager.dom.getElementAttribute(scriptWithNonce, 'nonce');
                nonceAttr = nonceAttr ? nonceAttr : scriptWithNonce.nonce;
                newScript.setAttribute('nonce', nonceAttr);
            }

            return newScript;
        }

        function isJavaScriptElement(element)
        {
            if (element && element.nodeName && element.nodeName.toLowerCase() === 'script') {
                // we have to re-create the element, otherwise wouldn't be executed
                var type = TagManager.dom.getElementAttribute(element, 'type');
                if (!type || String(type).toLowerCase() === 'text/javascript') {
                    return true;
                }
            }
            return false;
        }

        function doChildrenContainJavaScript(element)
        {
            return element && element.innerHTML && element.innerHTML.toLowerCase().indexOf("<script") !== -1;
        }

        function insertNode(parent, child, append, previousElement)
        {
            if (append || !parent.firstChild) {
                return parent.appendChild(child);
            } else {
                if (previousElement) {
                    return previousElement.parentNode.insertBefore(child, previousElement.nextSibling);
                }

                return parent.insertBefore(child, parent.firstChild);
            }
        }

        function moveNodes(parent, children, append)
        {
            var limit = 5000; // prevent endless loop
            var counter = 0;
            var child;
            var previousElement = null;

            while (counter in children && children[counter] && counter < limit) {
                child = children[counter];
                counter++;

                if (isJavaScriptElement(child)) {
                    // we have to re-create the element, otherwise wouldn't be executed
                    previousElement = insertNode(parent, cloneScript(child), append, previousElement);
                } else if (doChildrenContainJavaScript(child)) {
                    // it contains at least one script, we better move them individually...
                    // first we remove all children from the element to have only the plain element left
                    var subChildren = moveChildrenToArray(child);
                    previousElement = insertNode(parent, child, append, previousElement);
                    // then we move all nodes indidivdually into it
                    moveNodes(child, subChildren);
                } else {
                    previousElement = insertNode(parent, child, append, previousElement);
                }
            }
        }

        var parseDocument = null;
        var rawTextNames = ['noembed', 'noframes', 'xmp', 'iframe', 'style', 'textarea', 'title'];
        var animationAttributes = ['by', 'from', 'to', 'values'];
        var textAttributes = ['alt', 'aria-label', 'placeholder', 'title'];

        function addScriptUrls(root, urls)
        {
            var elements = root.querySelectorAll('*');
            var i, j, attribute, name, url, isScriptUrl;
            for (i = 0; i < elements.length; i++) {
                for (j = 0; j < elements[i].attributes.length; j++) {
                    attribute = elements[i].attributes[j];
                    name = attribute.name.toLowerCase();
                    url = attribute.value.replace(/^[\x00-\x20]+/, '').replace(/[\t\n\r]/g, '');
                    if (TagManager.utils.indexOfArray(animationAttributes, name) !== -1) {
                        isScriptUrl = url.toLowerCase().indexOf('javascript:') !== -1;
                    } else {
                        isScriptUrl = url.toLowerCase().indexOf('javascript:') === 0
                            && TagManager.utils.indexOfArray(textAttributes, name) === -1;
                    }
                    if (isScriptUrl) {
                        urls.push([elements[i].nodeName, attribute.name, elements[i].getAttribute('attributeName'), url].join(' '));
                    }
                }
                if (elements[i].nodeName.toLowerCase() === 'template' && elements[i].content) {
                    addScriptUrls(elements[i].content, urls);
                }
            }
        }

        function getScriptUrls(html, mode, noscriptName)
        {
            var container;
            if (mode === 'xml') {
                container = parameters.document.createElementNS('http://www.w3.org/1999/xhtml', 'template');
            } else {
                // this document has no window, so nothing in it runs or loads
                if (!parseDocument) {
                    parseDocument = parameters.document.implementation.createHTMLDocument('');
                }
                container = parseDocument.createElement('div');
            }

            if (mode === 'markup') {
                html = html.replace(/<(\/?)([a-z])/gi, '<$1x-$2');
            } else if (noscriptName) {
                // scripts are disabled in this parse, but noscript content is text on the page
                html = html.replace(/(<\/?)noscript/gi, '$1' + noscriptName);
            }

            container.innerHTML = html;
            var urls = [];
            addScriptUrls(container.content || container, urls);
            return urls.join('\n');
        }

        function getParseMode(html)
        {
            var implementation = parameters.document.implementation;
            if (!implementation || !implementation.createHTMLDocument) {
                return null;
            }
            if (!parameters.document.contentType || parameters.document.contentType === 'text/html') {
                return 'html';
            }
            if (parameters.document.createElementNS
                && parameters.document.createElementNS('http://www.w3.org/1999/xhtml', 'template').content) {
                try {
                    getScriptUrls(html, 'xml');
                    return 'xml';
                } catch (e) {
                }
            }
            return 'markup';
        }

        function getNoscriptName(html)
        {
            if (!/<\/?noscript/i.test(html)) {
                return '';
            }
            for (var i = 0; i < rawTextNames.length; i++) {
                if (!new RegExp('<\\/?' + rawTextNames[i], 'i').test(html)) {
                    return rawTextNames[i];
                }
            }
            return null;
        }

        function setFillers(pieces)
        {
            var inTag = false, quote = '', previous = '', previousSolid = '';
            var i, j, character;
            for (i = 0; i < pieces.length; i++) {
                if (!TagManager.utils.isString(pieces[i])) {
                    if (!inTag && previous === '<') {
                        pieces[i].filler = 'x';
                    } else if (!inTag || quote) {
                        pieces[i].filler = '';
                    } else if (previousSolid === '<' || previousSolid === '/' || previousSolid === '=') {
                        pieces[i].filler = 'x';
                    } else {
                        // a different name for each place, so that attribute names do not repeat
                        pieces[i].filler = 'x' + i;
                    }
                }
                var text = TagManager.utils.isString(pieces[i]) ? pieces[i] : pieces[i].filler;
                for (j = 0; j < text.length; j++) {
                    character = text.charAt(j);
                    if (quote) {
                        if (character === quote) {
                            quote = '';
                        }
                    } else if (inTag) {
                        if (character === '>') {
                            inTag = false;
                        } else if ((character === '"' || character === "'") && previousSolid === '=') {
                            quote = character;
                        }
                    } else if (previous === '<' && /[a-z\/]/i.test(character)) {
                        inTag = true;
                    }
                    previous = character;
                    if (!/\s/.test(character)) {
                        previousSolid = character;
                    }
                }
            }
        }

        function joinPieces(pieces, keep)
        {
            var html = '';
            var index = 0;
            for (var i = 0; i < pieces.length; i++) {
                if (TagManager.utils.isString(pieces[i])) {
                    html += pieces[i];
                } else {
                    html += keep[index] ? pieces[i].value : pieces[i].filler;
                    index++;
                }
            }
            return html;
        }

        function leaveOutScriptUrlValues(pieces)
        {
            var keep = [];
            var checked = [];
            var i;
            for (i = 0; i < pieces.length; i++) {
                if (!TagManager.utils.isString(pieces[i])) {
                    checked.push(pieces[i]);
                }
            }
            setFillers(pieces);
            if (!checked.length) {
                return joinPieces(pieces, keep);
            }

            var html = joinPieces(pieces, keep);
            var mode = getParseMode(html);
            var noscriptName = mode === 'html' ? getNoscriptName(html) : '';
            var urls = null;
            if (mode && noscriptName !== null) {
                urls = getScriptUrls(html, mode, noscriptName);
            }

            for (i = 0; i < checked.length; i++) {
                keep[i] = urls !== null && !(mode === 'markup' && checked[i].filler);
                if (keep[i]) {
                    try {
                        keep[i] = getScriptUrls(joinPieces(pieces, keep), mode, noscriptName) === urls;
                    } catch (e) {
                        keep[i] = false;
                    }
                }
                if (!keep[i]) {
                    TagManager.debug.log('Custom HTML tag: the value of variable "' + checked[i].name + '" was left out');
                }
            }

            return joinPieces(pieces, keep);
        }

        this.fire = function () {
            var html = parameters.customHtml;
            if (html && html.type === 'JoinedVariable') {
                var variables = html.getDefinition();
                var value = '', varReturn, theVarValue, isVariable, hasValueSet, escapedValue;
                var pieces = [], piecesLength = 0;
                for (var i = 0; i < variables.length; i++) {
                    varReturn = parameters.buildVariable(variables[i]);
                    isVariable = TagManager.utils.isObject(variables[i]);
                    theVarValue = varReturn.get();
                    hasValueSet = theVarValue !== false && theVarValue !== null && TagManager.utils.isDefined(theVarValue);

                    if (isVariable) {
                        if (TagManager.dom.isElementContext(value, 'script')) {
                            // instead of serializing the object, we make it accessible through a method so users can reference
                            // an object using eg "var mytest = {{myObj}}"
                            if (!TagManager.utils.isDefined(TagManager.customHtmlDataStore)) {
                                TagManager.customHtmlDataStore = [];
                            }
                            TagManager.customHtmlDataStore.push(theVarValue);
                            value += 'window.MatomoTagManager.customHtmlDataStore[' + (TagManager.customHtmlDataStore.length - 1) +']';
                        } else if (TagManager.dom.isElementContext(value, 'style')
                                 || TagManager.dom.isAttributeContext(value, 'style')) {
                            if (hasValueSet) {
                                // we need to make sure to print a value... we use a random value... if someone searches for it
                                // they can find the FAQ article
                                value += secureFilters.css(theVarValue);
                            } else {
                                value += 'mTmKpwoqM';
                            }
                        } else if (hasValueSet) {
                            if (TagManager.dom.isAttributeContext(value, 'href') || TagManager.dom.isAttributeContext(value, 'src')) {
                                escapedValue = secureFilters.uri(theVarValue);
                            } else {
                                escapedValue = secureFilters.html(theVarValue);
                            }
                            pieces.push(value.substring(piecesLength), {value: escapedValue, name: variables[i].name});
                            value += escapedValue;
                            piecesLength = value.length;
                        }
                    } else if (hasValueSet) {
                        // raw value entered by user, no escaping
                        value += theVarValue;
                    }
                }
                pieces.push(value.substring(piecesLength));
                html = leaveOutScriptUrlValues(pieces);
            } else {
                html = html.get();
            }
            if (html) {
                var div = parameters.document.createElement('div');
                div.innerHTML = html;
                if (div.childNodes) {
                    var children = moveChildrenToArray(div);

                    var htmlPosition = parameters.get('htmlPosition', 'bodyEnd');

                    var append = true;
                    if (htmlPosition === 'headStart' || htmlPosition === 'bodyStart') {
                        append = false;
                    }

                    if (htmlPosition === 'headStart' || htmlPosition === 'headEnd') {
                        moveNodes(parameters.document.head, children, append);
                    } else if (parameters.document.body) {
                        moveNodes(parameters.document.body, children, append);
                    } else {
                        // tag manager is embedded in head and loaded before body exists, need to wait for body to exist
                        TagManager.dom.onReady(function () {
                            moveNodes(parameters.document.body, children, append);
                        });
                    }
                }
            }
        };
    };
})();
