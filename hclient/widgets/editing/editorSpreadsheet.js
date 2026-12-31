/**
 * @file editorSpreadsheet.js
 * @brief Provides a wrapper class `EditorSpreadsheet` to integrate the jSpreadsheet editor.
 *
 * @fileOverview Provides a wrapper class `EditorSpreadsheet` to integrate the jSpreadsheet editor
 *               with a textarea element for spreadsheet editing capabilities.
 *               It supports lazy loading of jSpreadsheet assets and various configuration options.
 *
 * @project     Heurist academic knowledge management system
 *
 * @link        https://HeuristNetwork.org
 * @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
 * @license     https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 * @author      Brandon McKay   <blmckay13@gmail.com>
 * @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
 * @since       7.0
 */

//import JSSToolbar from "./spreadsheetToolbar";

class EditorSpreadsheet{

    static #defaultToolbar = [
        'settings', 'divisor',
        'undo', 'redo', 'divisor',
        'export', 'import', 'divisor',
        'font-family', 'font-size', 'divisor',
        'bold', 'italic', 'underline', 'strikethrough', 'divisor',
        'font-colour', 'font-fill', 'text-horizontal-align', 'text-vertical-align', 'divisor',
        'borders', 'cell-merge', 'comment', 'clear-formatting'
    ];

    static #divisor = {type: 'divisor'};

    #toolbarItems = new Map([
        ['settings', {
            type: 'icon',
            class: 'fa-solid fa-gear',
            tooltip: 'Edit settings for this spreadsheet',
            onclick: () => this.#editExportSettings()
        }],
        ['import', {
            type: 'icon',
            class: 'fa-solid fa-file-arrow-down',
            tooltip: 'Import table from a file',
            onclick: () => this.#importFile()
        }],
        ['export', {
            originalIndex: 2,
            type: 'icon',
            class: 'fa-solid fa-file-arrow-up',
            tooltip: 'Download table as file',
            onclick: () => this.#exportToFile()
        }],
        ['bold', {
            originalIndex: 7,
            type: 'icon',
            class: 'fa-solid fa-bold',
            onclick: () => this.#applyStyle('font-weight', 'bold'),
            updateState: (toolbar, toolbarInstance, item, worksheet) => EditorSpreadsheet.#updateToolbarItemState(item, worksheet, 'fontWeight', 'bold')
        }],
        ['italic', {
            type: 'icon',
            class: 'fa-solid fa-italic',
            onclick: () => this.#applyStyle('font-style', 'italic'),
            updateState: (toolbar, toolbarInstance, item, worksheet) => EditorSpreadsheet.#updateToolbarItemState(item, worksheet, 'fontStyle', 'italic')
        }],
        ['underline', {
            type: 'icon',
            class: 'fa-solid fa-underline',
            onclick: () => this.#applyStyle('text-decoration', 'underline'),
            updateState: (toolbar, toolbarInstance, item, worksheet) => EditorSpreadsheet.#updateToolbarItemState(item, worksheet, 'textDecoration', 'underline')
        }],
        ['strikethrough', {
            type: 'icon',
            class: 'fa-solid fa-strikethrough',
            onclick: () => this.#applyStyle('text-decoration', 'line-through'),
            updateState: (toolbar, toolbarInstance, item, worksheet) => EditorSpreadsheet.#updateToolbarItemState(item, worksheet, 'textDecoration', 'line-through')
        }],
        ['comment', {
            type: 'icon',
            class: 'ui-icon ui-icon-comment',
            onclick: () => this.#handleComment()
        }],
        ['clear-format', {
            type: 'icon',
            class: 'fa-solid fa-text-slash',
            onclick: () => this.#clearFormatting()
        }],
        ['undo', {originalIndex: 0, class: 'ui-icon ui-icon-undo'}],
        ['redo', {originalIndex: 1, class: 'ui-icon ui-icon-redo'}],
        ['font-family', {originalIndex: 4}],
        ['font-size', { // @todo - replace with number dropdown, showing 6 -> 12 14 18 24 36, allow value enter
            originalIndex: 5,
            type: 'dropdown',
            class: 'ui-icon ui-icon-text-size',
            onload: (element) => {
        ['font-colour', {
            originalIndex: 8,
            class: 'fa-solid fa-font h-toolbar-fontcolour',
            updateState: (toolbar, toolbarInstance, item, worksheet) => {

                const cell = worksheet.selectedCell;
                if(!cell || cell.length < 1){
                    return;
                }

                const cellObject = worksheet.records[cell[1]]?.[cell[0]];
                if(!cellObject || !cellObject.element){
                    return;
                }

                item.style.borderColor = cellObject.element.style.color || 'black';
            }
        }],
        ['font-fill', {
            originalIndex: 9,
            class: 'fa-solid fa-fill h-toolbar-fontfill',
            updateState: (toolbar, toolbarInstance, item, worksheet) => {
                const cell = worksheet.selectedCell;
                if(!cell || cell.length < 1){
                    return;
                }

                const cellObject = worksheet.records[cell[1]]?.[cell[0]];
                if(!cellObject || !cellObject.element){
                    return;
                }

                item.style.borderColor = cellObject.element.style.backgroundColor || 'white';
            }
        }],
        ['text-horizontal-align', {originalIndex: 6, class: {left: 'fa-solid fa-align-left', center: 'fa-solid fa-align-center', right: 'fa-solid fa-align-right', justify: 'fa-solid fa-align-justify'}}],
        ['text-vertical-align', {originalIndex: 10, class: {vertical_align_top: 'ui-icon ui-icon-align-top', vertical_align_center: 'ui-icon ui-icon-align-middle', vertical_align_bottom: 'ui-icon ui-icon-align-bottom'}}],
        ['cell-merge', {originalIndex: 11, class: 'ui-icon ui-icon-cell-merge'}],
        ['fullscreen', {originalIndex: 14, class: 'ui-icon ui-icon-fullscreen'}],
        ['borders', {originalIndex: 12, class: {
    ]);

    static #dataEvents = new Set([
        'onafterchanges', 'onchangestyle',
        'oninsertrow', 'ondeleterow', 'onmoverow',
        'oninsertcolumn', 'ondeletecolumn', 'onmovecolumn',
        'onsort', 'onundo', 'onredo',
        'onresizecolumn', 'onresizerow',
        'oncomment'
    ]);

    static #localeDictionary = new Set([
        'Show', 'Search', 'entries', 'Column name', 'Change column type', 'Insert a new column before', 'Insert a new column after',
        'Delete selected columns', 'Rename this column', 'Order ascending', 'Order descending', 'Insert a new row before', 'Insert a new row after',
        'Delete selected rows', 'Edit comments', 'Add comments', 'Comments', 'Clear comments', 'Copy', 'Paste', 'Save as',
        'About', 'Are you sure?', 'This action will destroy any existing merged cells. Are you sure?', 'Invalid merged properties',
        'No cell selected', 'Rename this worksheet', 'Delete this worksheet', 'It was not possible to rename worksheet due conflict name',
        'Cut', 'Hide', 'Unhide', 'Select All', 'Blanks', 'Add current selection to filter', 'Rename this cell',
        'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
        'January', 'February', 'March', 'April', 'June', 'July', 'August', 'September', 'October', 'November', 'December',
        'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday',
        'Done', 'Reset', 'Update'
    ]);
    #dictionarySet = false;

    static #highlightClasses = ['highlight-selected', 'highlight', 'highlight-top', 'highlight-bottom', 'highlight-left', 'highlight-right'];

    static #reversedAttributes = ['data-x', 'data-y']; // ignore these attributes, as JSS uses them
    static #dataAttributes = new Set(['id', 'class', 'title', 'style', 'alt', 'width', 'height', 'dir', 'lang', 'rel', 'target', 'role', 'comment']);

    #DEBUG = false;

    #inputDiv;
    #input;
    #inputDisplay = '';

    #editor;
    #editorContainer;
    #importInput;

    #jspreadsheet;
    #defaultConfig = {
        allowExport: true,
        worksheets: []
    };
    #defaultSheetConfig = {
        data: [],
        columns: [],
        minDimensions: [4, 3],
        tableOverview: true,
        tableHeight: '25em',
        tableWidth: '50em',
        worksheetName: 'Sheet'
    };
    #configuration = {};

    #data = {};
    #initialInput;
    #initialTableValue;
    #initialAttributes = [];

    #handledTypes = ['csv', 'json', 'table'];
    #downloadTypes = ['csv', 'json', 'xlsx'];
    #dataType;

    #options = {
        export: {
            type: '',
            headers: true,
            raw: true,
            styling: false
        },
        csvParsing: {
            delimiter: null,
            firstRowHeader: null
        },
        download: {
            type: 'csv'
        }
    };

    #loadingScripts = false;

    #toolbar = null;

    constructor(_inputElement, config = {}){

        if(_inputElement instanceof jQuery){
            _inputElement = _inputElement[0];            
        }

        if(!_inputElement || !(_inputElement instanceof HTMLElement)){
            throw new Error('No input element has been provided');
        }

        if(_inputElement.classList.contains('input-div')){
            this.#inputDiv = _inputElement;
            this.#input = _inputElement.querySelector('textarea');
        }else if(_inputElement.tagName === 'TEXTAREA'){
            this.#input = _inputElement;
            this.#inputDiv = _inputElement.closest('.input-div');
        }

        if(!(this.#input instanceof HTMLTextAreaElement) || !(this.#inputDiv instanceof HTMLElement)){
            throw new Error('Unable to determine the source textarea and the input container');
        }

        this.#configuration = typeof config === 'object' && config instanceof Object ? config : this.#defaultConfig;
    }

    #parseData(){

        let data = this.#input.value.trim();

        if(data === ''){
            this.#dataType = 'csv';
            this.#options.export.type = 'table';
            return '';
        }

        if(/^<table/.test(data)){
            this.#dataType = 'table';
            return this.#parseTable(data);
        }

        try{

            const json = JSON.parse(data);

            if(!Array.isArray(json)){
                throw new Error('JSON must contain an array.');
            }

            this.#dataType = 'json';

            return this.#parseJSON(json);

        }catch(error){

            this.#logError(error);
            if(/^[\[{]/.test(data)){
                throw new Error(`Invalid JSON: ${error.message}`);
            }
        }

        try{
            this.#dataType = 'csv';
            return this.#parseCSV(data);
        }catch(error){

            if(error.message === 'waiting'){
                return null;
            }

            this.#logError(error);
            throw new Error('Unknown data provided.');
        }
    }

    #parseJSON(json){

        if(Array.isArray(json) && json.length === 0 || Object.keys(json).length === 0){
            throw new Error('JSON data cannot be empty.');
        }

        // Array of objects
        if(json[0] && typeof json[0] === 'object' && !Array.isArray(json[0])){

            const columns = Object.keys(json[0]);

            if(columns.length === 0){
                throw new Error('JSON object is missing keys.');
            }

            const data = json.map(row => columns.map(column => row[column] ?? ''));

            return [{
                data: data,
                columns: columns.map(column => ({ title: column, type: 'text', name: column }))
            }];
        }

        // Array of arrays
        if(json.every(Array.isArray)){
            return [{
                data: json,
                columns: json[0].map((_, index) => ({ title: `Column ${index + 1}`, type: 'text', name: `column${index}` }))
            }];
        }

        throw new Error('No data.');
    }

    #parseCSV(data){

        if(this.#options.csvParsing.firstRowHeader === null){
            this.#getParseCSVSettings(data);
            throw new Error('waiting');
        }

        const rows = [];

        let row = [];
        let field = '';
        let isQuoted = false;

        for(let i = 0; i < data.length; i ++){

            const prev = i === 0 ? '' : data[i - 1];
            const char = data[i];
            const next = data[i + 1];

            // Quote mark
            if(char === '"'){

                if(isQuoted && prev === '\\'){
                    field = field.slice(0, -1); // remove slash
                    field += '"';
                }else{
                    isQuoted = !isQuoted;
                }

                continue;
            }

            // Special characters outside of quotes
            if(char === this.#options.csvParsing.delimiter && !isQuoted){ // Delimiter outside of quotes

                row.push(field);
                field = '';

                continue;
            }else if((char === "\n" || char === "\r") && !isQuoted){ // Line Feed/Newline outside of quotes

                if(char === "\n" && next === "\r"){
                    i ++;
                }

                row.push(field);
                rows.push(row);

                field = '';
                row = [];

                continue;
            }

            field += char;
        }

        if(isQuoted){
            throw new Error('CSV contains unclosed quoted field.');
        }

        row.push(field);
        rows.push(row);

        // Cleanup empty rows
        while(rows.length && rows[rows.length - 1].every(cell => cell === '')){
            rows.pop();
        }

        if(rows.length === 0){
            return [{data: [], columns: []}];
        }

        const columns = rows[0].map((column, index) => (
            {
                title: this.#options.csvParsing.firstRowHeader ? column : `Column ${index + 1}`,
                type: 'text',
                name: `column${index}`
            }
        ));

        if(this.#options.csvParsing.firstRowHeader){
            rows.shift();
        }

        return [{
            data: rows,
            columns: columns
        }];
    }

    #parseTable(data){

        data = data.trim();

        if(!/^<table/.test(data)){
            return;
        }

        this.#createEditorContainer();

        this.#editorContainer.innerHTML = data;

        const config = this.#getConfiguration();
        config['minDimensions'] = [4, 3];
        config['tableOverview'] = true;
        config['tableHeight'] = '25em';
        config['tableWidth'] = '50em';
        config['worksheetName'] = 'Sheet';

        this.#jspreadsheet = jspreadsheet(this.#editorContainer.querySelector('table'), config);
        this.#editor = this.#inputDiv.querySelector('.jss_spreadsheet');
        this.#initialInput = this.#input.value;
        this.#initialTableValue = this.#serialiseData() ?? '';
    }

    #getParseCSVSettings(data){

        this.#options.csvParsing.delimiter = this.#options.csvParsing.delimiter && this.#options.csvParsing.delimiter !== ''
            ? this.#options.csvParsing.delimiter : this.#detectDelimiter(data);

        let modal;
        let dialog = this.#inputDiv.querySelector('.heurist-jss-parse-csv');

        if(!dialog){

            dialog = document.createElement('div');
            dialog.classList.add('heurist-jss-parse-csv');
            dialog.style.display = 'none';

            dialog.innerHTML = `Delimiter: <select name="csv-delimiter">
                <option value=",">, (Comma)</option>
                <option value="\t">\\t (Tab)</option>
                <option value="|">| (Pipe)</option>
                <option value="semicolon">\; (Semicolon)</option>
            </select><br><br>
            <label><input type="checkbox" name="columns-first-row" checked="checked" /> Treat first row as columns</label>
            <div style="position: absolute; bottom: 1em; right: 1em;">
                <button class="ui-button-action ui-button ui-corner-all ui-widget">Proceed</button>
                <button class="ui-button ui-corner-all ui-widget" style="margin-left: 1em;">Cancel</button>
            </div>`;

            this.#inputDiv.append(dialog);

            let $__continueParse = () => {

                let delimiter = dialog.querySelector('[name="csv-delimiter"]').value;
                delimiter = delimiter === 'semicolon' ? ';' : delimiter;
                if(!delimiter || delimiter === ''){
                    return;
                }
                this.#options.csvParsing.delimiter = delimiter;

                this.#options.csvParsing.firstRowHeader = dialog.querySelector('[name="columns-first-row"]').checked;

                modal.close();

                this.show();
            };

            let $__closeModal = () => {
                modal.close();
                this.#switchToText();
            };

            dialog.querySelector('button:nth-child(1)').addEventListener('click', $__continueParse);
            dialog.querySelector('button:nth-child(2)').addEventListener('click', $__closeModal);

            jSuites.dropdown(dialog.querySelector('[name="csv-delimiter"]'), {
                width: '12.5em'
            });
        }

        let delimiter = this.#options.csvParsing.delimiter && this.#options.csvParsing.delimiter !== ''
            ? this.#options.csvParsing.delimiter : '\t';
        delimiter = delimiter === ';' ? 'semicolon' : delimiter;
        dialog.querySelector('[name="csv-delimiter"]').value = delimiter;

        modal = jSuites.modal(dialog, {
            title: window.hWin.HR('CSV Parsing'),
            closed: false,
            width: '22.5em',
            height: '17.5em'
        });
    }

    #detectDelimiter(data){

        const delimiters = [',', "\t", '|', ';'];

        const firstLine = data.split(/\r?\n/)[0];

        const delimiterResults = delimiters.map((delimiter) => ({
            delimiter: delimiter, count: firstLine.split(delimiter).length
        }));

        return delimiterResults.sort((a, b) => b.count - a.count)[0].delimiter;
    }

    show(){

        if(typeof jspreadsheet !== 'function'){
            this.#loadScripts();
            return;
        }else if(this.#jspreadsheet){
            return this.#jspreadsheet;
        }

        this.#setupDictionary(); // setup translation labels

        this.#inputDisplay = this.#input.style.display;
        this.#input.style.display = 'none';

        try{
            this.#data = this.#parseData();
        }catch(error){
            console.error(error);
            this.#switchToText();
            return;
        }

        if(this.#data === null){
            return;
        }

        this.#options.export.type = this.#dataType;

        if(this.#jspreadsheet){
            return this.#jspreadsheet;
        }

        const config = this.#getConfiguration();
        const worksheetConfig = structuredClone(this.#defaultSheetConfig);

        if(this.#data?.[0]){

            this.#extractInlineCells();

            worksheetConfig['data'] = this.#data[0].data;
            worksheetConfig['columns'] = this.#data[0].columns;
        }

        config.worksheets.push(worksheetConfig);

        this.#createEditorContainer();

        // Init editor
        this.#jspreadsheet = jspreadsheet(this.#editorContainer, config);
        this.#editor = this.#inputDiv.querySelector('.jss_spreadsheet');
        this.#initialInput = this.#input.value;
        this.#initialTableValue = this.#serialiseData() ?? '';

        this.#applyInitialAttributes();

        return this.#jspreadsheet;
    }

    #extractInlineCells(){

        if(!['csv', 'json'].includes(this.#dataType)){
            this.#initialAttributes = [];
            return;
        }

        const parser = new DOMParser();

        this.#data[0].data.forEach((row, y) => {

            this.#initialAttributes.push({});

            row.forEach((cell, x) => {

                if(typeof cell !== 'string' || !cell.startsWith('<jss-cell') || !cell.endsWith('</jss-cell>')){
                    this.#initialAttributes[y][x] = '';
                    return;
                }

                const stub = parser.parseFromString(cell, 'text/html');
                const element = stub.body.firstChild;

                const attributes = this.#getAttributes(element);

                this.#initialAttributes[y][x] = attributes;//.join(' ');

                this.#data[0].data[y][x] = element.innerHTML;
            });
        });
    }

    #applyInitialAttributes(){

        for(let y = 0; y < this.#initialAttributes.length; y ++){

            for(const x in this.#initialAttributes[y]){

                const td = this.#jspreadsheet[0].getCellFromCoords(x, y);

                if(!td){
                    continue;
                }

                for(let i = 0; i < this.#initialAttributes[y][x].length; i++){

                    // Get cell attributes and split by '='
                    const cellName = jspreadsheet.helpers.getCellNameFromCoords(x, y);
                    const [attrName, attrValue] = this.#initialAttributes[y][x][i].split('=');

                    if(EditorSpreadsheet.#reversedAttributes.includes(attrName)){ // is an attribute used by JSS
                        continue;
                    }

                    if(attrName === 'comment'){ // apply comments, not as an attribute
                        this.#jspreadsheet[0].setComments(cellName, attrValue.slice(1, -1));
                        continue;
                    }

                    td.setAttribute(attrName, attrValue.slice(1, -1));
                }
            }
        }
    }

    #getConfiguration(){

        const config = structuredClone(this.#defaultConfig);

        config.onbeforecreateworksheet = (config, index) => ({ worksheetName: `Sheet ${index + 1}` });

        config.onevent = (event, a, b, c, d) => {

            if(event === 'onchangestyle'){
                this.#options.export.styling = true;
            }

            if(this.#jspreadsheet && EditorSpreadsheet.#dataEvents.has(event)){
                this.#updateInput();
            }
        };

        config.toolbar = (toolbar) => {


            // Update existing toolbar items
            for(const [item, details] of this.#toolbarItems){

                const itemIndex = details.originalIndex;
                const iconClass = details.class;
                const updateState = details.updateState;

                const toolbarItem = toolbar.items[itemIndex];

                if(Number.isNaN(Number.parseInt(itemIndex, 10)) || !iconClass || !toolbarItem){
                    continue;
                }

                if(typeof updateState === 'function'){ // Update toolbar item cosmetics when changed
                    toolbar.items[itemIndex].updateState = updateState;
                }

                if(typeof details.onload === 'function'){ // Icon + Dropdown combo
                    toolbar.items[itemIndex].onload = details.onload;
                }

                if(itemIndex != 5){
                    toolbar.items[itemIndex].content = ''; // remove text used by Material Font
                }

                if(typeof iconClass === 'string'){ // Standard icon item
                    toolbar.items[itemIndex].class = iconClass;
                    continue;
                }

                // Replace dropdown options with icon html
                toolbar.items[itemIndex].render = (iconKey) => {console.log(iconKey);
                    return iconClass[iconKey] ? `<i class="${iconClass[iconKey]}"></i>` : iconKey;
                };

                if(itemIndex == 12){
                    const originalOnLoad = toolbar.items[itemIndex].onload
                    toolbar.items[itemIndex].onload = (e, t) => {

                        originalOnLoad(e, t); // run original loader, adds extra controls

                        // Update palette icon
                        const colourPickerIcon = e.querySelector('i.material-icons');
                        if(!colourPickerIcon){
                            return;
                        }
                        colourPickerIcon.classList.remove('material-icons');
                        colourPickerIcon.classList.add(...iconClass['color_lens'].split(' '));

                        colourPickerIcon.style.fontSize = '18px';
                        colourPickerIcon.innerHTML = '';

                        // Add class to display options cleanly
                        const icons = e.querySelectorAll('.jpicker-content.jpicker-columns i');
                        icons.forEach((icon, index) => {
                            icon.classList.add('jtoolbar-item-bordermenu');
                        });
                    };
                }
            }

            // Update export item
            const saveItem = this.#toolbarItems.get('export');
            if(saveItem.originalIndex >= 0){

                toolbar.items[saveItem.originalIndex] = saveItem;

                if(typeof tabularjs === 'function'){ // Add file import if Tabular is loaded

                    // Add file import
                    toolbar.items.splice(saveItem.originalIndex, 0, this.#toolbarItems.get('import'));

                    toolbar.items.splice(saveItem.originalIndex, 0, EditorSpreadsheet.#divisor);
                }
            }

            toolbar.items.unshift(EditorSpreadsheet.#divisor);

            // Add edit settings item
            toolbar.items.unshift(this.#toolbarItems.get('settings'));

            return toolbar;
        };

        return config;
    }

    #createEditorContainer(){

        // Editor container
        this.#editorContainer = document.createElement('div');
        this.#editorContainer.classList.add('heurist-spreadsheet-editor');
        this.#editorContainer.style.display = 'inline-block';
        this.#inputDiv.prepend(this.#editorContainer);

        if(typeof tabularjs === 'function'){ // setup importer

            this.#importInput = document.createElement('input');
            this.#importInput.classList.add('heurist-jss-file-upload');
            this.#importInput.type = 'file';
            this.#importInput.accept = '.xlsx,.xls,.ods,.xml,.html,.htm,.csv,.tsv,.tab,.txt,.wks,.wk1,.wk3,.wk4,.123,.dif,.slk,.sylk,.dbf';

            this.#importInput.addEventListener('change', async (event) => {

                const file = event.target.files[0];
                if(!file) { return; }

                const result = await tabularjs(file);

                let idx = 0;
                for(const worksheet of result.worksheets){

                    const sheetData = worksheet.data;
                    this.#jspreadsheet[idx].setData(sheetData);

                    idx ++;

                    break; // @todo - remove once worksheet handling has been finalised
                }
            });
        }
    }

    hide(){

        this.destroy();

        this.#input.style.display = this.#inputDisplay;
    }

    #updateInput(){

        const tableValue = this.#serialiseData();
        // Keep the original field text when the grid is unchanged or edits are undone.
        const value = tableValue === this.#initialTableValue ? this.#initialInput : tableValue;
        if(value === this.#input.value || !tableValue){
            return;
        }

        this.#input.value = value;
        this.#input.dispatchEvent(new Event('change', {bubbles: false}));
    }

    #serialiseData(){

        let type = this.#handledTypes.includes(this.#options.export.type) ? this.#options.export.type : '';
        type = type === '' && this.#dataType !== '' ? this.#dataType : type;

        switch(type){
            case 'json':
                return this.#toJSON();
            case 'csv':
                return this.#toCSV();
            case 'table':
                return this.#toTable();
            default:
                window.hWin.HEURIST4.msg.showMsgFlash('Please select an export format...', 3000);
                this.#editExportSettings();
                return null;
        }
    }

    #editExportSettings(){

        let modal;
        let dialog = this.#editorContainer.querySelector('.heurist-jss-export-format');

        if(!dialog){

            dialog = document.createElement('div');
            dialog.classList.add('heurist-jss-export-format');
            dialog.style.display = 'none';

            dialog.innerHTML = `Select an output format below:<br><br>
            <label><input type="radio" name="export-format" value="table" /> Table</label><br>
            <label><input type="radio" name="export-format" value="csv" /> CSV</label><br>
            <label><input type="radio" name="export-format" value="json" /> JSON</label><br>
            <br>Additional settings:<br>
            <label><input type="checkbox" name="include-styling" /> Include styling (recommended for table mode only)</label><br>
            <label><input type="checkbox" name="include-headers" /> Include column headers</label><br>
            <label><input type="checkbox" name="raw-output" /> Get data (e.g. formula result not the formula itself)</label><br>
            <div style="position: absolute; bottom: 1em; right: 1em;">
                <button class="ui-button-action ui-button ui-corner-all ui-widget">Save settings</button>
                <button class="ui-button ui-corner-all ui-widget" style="margin-left: 1em;">Cancel</button>
            </div>`;

            this.#editorContainer.append(dialog);

            let $__performExport = () => {

                this.#options.export = {
                    type: dialog.querySelector('[name="export-format"]:checked').value,
                    headers: dialog.querySelector('[name="include-headers"]').checked,
                    raw: dialog.querySelector('[name="raw-output"]').checked,
                    styling: dialog.querySelector('[name="include-styling"]').checked
                }

                modal.close();

                this.#updateInput();
            };

            let $__closeModal = () => {
                modal.close();
            };

            dialog.querySelector('button:nth-child(1)').addEventListener('click', $__performExport);
            dialog.querySelector('button:nth-child(2)').addEventListener('click', $__closeModal);
        }

        const exportType = this.#handledTypes.includes(this.#options.export.type) ? this.#options.export.type : 'csv';
        dialog.querySelector(`[name="export-format"][value="${exportType}"]`).checked = true;

        dialog.querySelector(`[name="include-styling"]`).checked = this.#options.export.styling;
        dialog.querySelector(`[name="include-headers"]`).checked = this.#options.export.headers;
        dialog.querySelector(`[name="raw-output"]`).checked = this.#options.export.raw;

        modal = jSuites.modal(dialog, {
            title: window.hWin.HR('Settings'),
            closed: false,
            width: '35em',
            height: '25em',
            onopen: () => {},
            onclose: () => {}
        });
    }

    #toJSON(){

        let data = this.#getData();

        if(this.#options.export.headers){

            const headers = this.#jspreadsheet[0].getHeaders().split(',');

            data = data.map(row => {

                let rowData = {};
                for(let i = 0; i < headers.length; i++){
                    rowData[headers[i]] = row[i] ?? '';
                }

                return rowData;
            });
        }

        return JSON.stringify(data);
    }

    #toCSV(){

        let data = this.#getData();

        data = data.map(row => 
            row.map(value => {
                const text = String(value ?? '');
                return `"${text.replace(/"/g, '\\"')}"`;
            }).join(',') // "\t"
        );

        if(this.#options.export.headers){
            const headers = this.#jspreadsheet[0].getHeaders().split(',');
            data.unshift(headers);
        }

        return data.join("\n");
    }

    #toTable(){

        const headers = this.#jspreadsheet[0].getHeaders().split(',');
        const data = this.#jspreadsheet[0].getData(false, this.#options.export.raw);

        let table = `<table>`;

        table += '<colgroup>';
        let headerHTML = '<thead><tr>';
        headers.forEach((header, index) => {
            const col = this.#jspreadsheet[0].cols[index].colElement;
            table += `<col width="${col.getAttribute('width')}">`;
            headerHTML += `<th>${header}</th>`
        });
        table += '</colgroup>';
        headerHTML += `</tr></thead>`;

        if(this.#options.export.headers){
            table += headerHTML;
        }

        let y = 0;
        table += '<tbody>';
        data.forEach(row => {

            const rowElement = this.#jspreadsheet[0].rows[y].element;
            table += `<tr${rowElement.style.cssText !== '' ? ` style="${rowElement.style.cssText}"` : ''}>`;

            let x = 0;

            row.forEach(cell => {

                if(typeof cell === 'boolean' || typeof cell === 'number'){
                    cell = String(cell);
                }
                if(cell.indexOf('type="checkbox"') > 0){ // get boolean value
                    cell = this.#jspreadsheet[0].getValueFromCoords(x, y);
                    cell = String(cell);
                }

                const attributes = this.#options.export.styling ? this.#getCellAttributes(x, y) : '';
                x ++;

                cell.replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');

                table += `<td${attributes !== '' ? ` ${attributes}` : ''}>${cell ?? ''}</td>`;
            });
            table += '</tr>';

            y ++;
        });
        table += '</tbody></table>';

        return table;
    }

    #getData(){

        const data = this.#jspreadsheet[0].getData(false, this.#options.export.raw);

        let y = -1;
        return data.map(row => {

            ++ y;
            let x = 0;

            return row.map(cell => {

                if(typeof cell === 'boolean' || typeof cell === 'number'){
                    cell = String(cell);
                }

                if(cell.indexOf('type="checkbox"') > 0){ // get boolean value
                    cell = this.#jspreadsheet[0].getValueFromCoords(x, y);
                    cell = String(cell);
                }

                const attributes = this.#options.export.styling ? ` ${this.#getCellAttributes(x, y)}` : '';
                x ++;

                cell.replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');

                return attributes !== '' ? `<jss-cell${attributes}>${cell}</jss-cell>` : cell;
            });
        });
    }

    #getCellAttributes(x, y){

        const cellName = jspreadsheet.helpers.getCellNameFromCoords(x, y);
        const td = this.#jspreadsheet[0].getCellFromCoords(x, y);
        if(!td){
            return '';
        }

        // Get all cell attributes
        let attributes = this.#getAttributes(td);

        // Handle cell comment
        let commentIndex = attributes.findIndex(attribute => attribute.startsWith('comment='));
        let comment = this.#jspreadsheet[0].getComments(cellName);
        if(comment !== ''){

            comment = `comment="${comment}"`;

            commentIndex >= 0 ? attributes[commentIndex] = comment : attributes.push(comment);
        }

        return attributes.join(' ');
    }

    #getAttributes(element){

        let attributes = [];
        for(const attr of element.attributes){

            const attrNameLower = attr.name.toLowerCase();
            let attrValue = attr.value;
            if(EditorSpreadsheet.#reversedAttributes.includes(attrNameLower)
                || (!EditorSpreadsheet.#dataAttributes.has(attrNameLower) && !/^(?:data-*|aria-*)/.test(attrNameLower))){

                continue;
            }

            if(attrNameLower === 'class'){ // remove highlight/selection classes

                const classes = element.classList.value.split(' ');
                attrValue = classes.filter(className => !EditorSpreadsheet.#highlightClasses.includes(className)).join(' ');
            }

            if(attrValue.trim() === ''){
                continue;
            }

            attributes.push(`${attr.name}="${attrValue}"`);
        }

        return attributes;
    }

    #loadScripts(){

        if(this.#loadingScripts){
            return;
        }

        this.#loadingScripts = true;

        // CSS styles
        $.getStyles('https://cdn.jsdelivr.net/npm/jsuites@6/dist/jsuites.min.css');
        $.getStyles('https://cdn.jsdelivr.net/npm/jspreadsheet-ce@5/dist/jspreadsheet.min.css');

        $.getMultiScriptsSequental([
            'https://cdn.jsdelivr.net/npm/jsuites@6/dist/jsuites.min.js', // Required, jSuites
            'https://cdn.jsdelivr.net/npm/jspreadsheet-ce@5/dist/index.min.js', // Core, jSpreadsheet
            'https://cdn.jsdelivr.net/npm/tabularjs@2/dist/index.min.js', // for file upload, TabularJS
            'https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.mini.min.js' // for file export in spreadhseet formats, SheetJS
        ])
        .then(() => {
            this.show();
        })
        .catch((error) => {
            this.#logError(error);
            window.hWin.HEURIST4.msg.showMsg_ScriptFail();
            this.#switchToText();
        })
        .finally(() => {
            this.#loadingScripts = false;
        });
    }

    destroy(){

        if(this.#jspreadsheet){
            jspreadsheet.destroy(this.#editor);
            //this.#jspreadsheet[0].closeEditor();
            this.#jspreadsheet = null;
        }

        if(this.#editorContainer){

            this.#editorContainer.remove();

            this.#editor = null;
            this.#editorContainer = null;
        }

        // Reset class variables
        this.#data = {};
        this.#initialInput = null;
        this.#initialTableValue = null;
        this.#dataType = '';

        this.#options.csvParsing = {
            firstRowHeader: null,
            delimiter: null
        };
    }

    #switchToText(){

        const formatSwitchers = this.#inputDiv.querySelectorAll('.smallbutton');
        const textOption = Array.from(formatSwitchers).find(switcher => switcher.textContent.includes('text'));

        if(textOption){
            const event = new Event('click', {bubbles: false});
            textOption.dispatchEvent(event);
        }
    }

    clear(){
        this.#jspreadsheet[0].setData([]);
        this.#updateInput();
    }

    #logError(error){
        if(this.#DEBUG){
            console.error(error);
        }
    }

    #setupDictionary(){

        if(typeof window.hWin.HR !== 'function' || this.#dictionarySet){
            return;
        }

        const dictionary = {};
        for(const term of EditorSpreadsheet.#localeDictionary){
            dictionary[term] = window.hWin.HR(term);
        }

        jspreadsheet.setDictionary(dictionary);

        this.#dictionarySet = true;
    }

    #importFile(){
        if(this.#importInput){
            this.#importInput.click();
        }
    }

    #requestDownloadType(){

        let modal;
        let dialog = this.#inputDiv.querySelector('.heurist-jss-download-format');

        if(!dialog){

            dialog = document.createElement('div');
            dialog.classList.add('heurist-jss-download-format');
            dialog.style.display = 'none';

            dialog.innerHTML = `Select a format to export as:<br><br>
            <select id="download-type">
                <option value="csv">CSV</option>
                <option value="json">JSON</option>
                <option value="xlsx">XLSX</option>
            </select>
            <div style="position: absolute; bottom: 1em; right: 1em;">
                <button class="ui-button-action ui-button ui-corner-all ui-widget">Download</button>
                <button class="ui-button ui-corner-all ui-widget" style="margin-left: 1em;">Cancel</button>
            </div>`;

            this.#inputDiv.append(dialog);

            let $__continueParse = () => {

                let type = dialog.querySelector('#download-type').value;
                if(!type || type === ''){
                    return;
                }

                this.#options.download.type = type;
                this.#exportToFile(type);

                modal.close();
            };

            let $__closeModal = () => {
                modal.close();
            };

            dialog.querySelector('button:nth-child(1)').addEventListener('click', $__continueParse);
            dialog.querySelector('button:nth-child(2)').addEventListener('click', $__closeModal);

            jSuites.dropdown(dialog.querySelector('#download-type'), {
                width: '12.5em'
            });
        }

        const downloadType = this.#downloadTypes.includes(this.#options.download.type) ? this.#options.download.type : 'csv';
        dialog.querySelector('#download-type').value = downloadType;

        modal = jSuites.modal(dialog, {
            title: window.hWin.HR('File download format'),
            closed: false,
            width: '22.5em',
            height: '15em'
        });
    }

    #exportToFile(format){

        if(!format){
            this.#requestDownloadType();
            return;
        }

        let downloadType = format ?? 'csv';
        downloadType = downloadType === 'xlsx' && typeof XLSX !== 'object' ? 'csv' : downloadType;

        switch(downloadType){

            case 'json':

                const json = this.#jspreadsheet[0].getData(null, null, null, true);
                const blob = new Blob([JSON.stringify(json, null, 2)], {type: 'application/json'});

                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'spreadsheet.json';
                link.click();

                link.remove();

                break;

            case 'xlsx':

                const headers = this.#jspreadsheet[0].getHeaders().split(',');
                const data = this.#jspreadsheet[0].getData();

                const worksheetData = [headers, ...data];

                const worksheet = XLSX.utils.aoa_to_sheet(worksheetData);
                const workbook = XLSX.utils.book_new();

                XLSX.utils.book_append_sheet(workbook, worksheet, 'Sheet 1');
                XLSX.writeFile(workbook, 'spreadsheet.xlsx');

                break;

            default: // csv

                this.#jspreadsheet[0].download();
                break;
        }
    }

    #handleComment(remove = false){

        const selection = this.#jspreadsheet[0].selectedCell;

        const x = Number.parseInt(selection[0], 10);
        const y = Number.parseInt(selection[1], 10);

        const cellName = jspreadsheet.helpers.getCellNameFromCoords(x, y);

        if(remove){
            this.#jspreadsheet[0].setComments(cellName, null); // remove
            return;
        }

        const existingComment = this.#jspreadsheet[0].getComments(cellName);

        let modal;
        let dialog = this.#inputDiv.querySelector('.heurist-jss-edit-comment');

        if(!dialog){

            dialog = document.createElement('div');
            dialog.classList.add('heurist-jss-edit-comment');
            dialog.style.display = 'none';

            dialog.innerHTML = `Comment:<br>
            <textarea type="text" id="jspreadsheetComment" cols="30" rows="5"></textarea>
            <div style="position: absolute; bottom: 1em; right: 1em;">
                <button class="ui-button-action ui-button ui-corner-all ui-widget">Save</button>
                <button class="ui-button ui-corner-all ui-widget" style="margin-left: 1em;">Cancel</button>
            </div>`;

            this.#inputDiv.append(dialog);

            let $__continueParse = () => {

                let comment = dialog.querySelector('#jspreadsheetComment').value;
                if(!comment || comment === ''){
                    this.#jspreadsheet[0].setComments(cellName, null); // remove
                    return;
                }

                this.#jspreadsheet[0].setComments(cellName, comment); // save

                modal.close();
            };

            let $__closeModal = () => {
                modal.close();
            };

            dialog.querySelector('button:nth-child(1)').addEventListener('click', $__continueParse);
            dialog.querySelector('button:nth-child(2)').addEventListener('click', $__closeModal);
        }

        dialog.querySelector('#jspreadsheetComment').value = existingComment;

        modal = jSuites.modal(dialog, {
            title: window.hWin.HR('Edit cell comment'),
            closed: false,
            width: '22.5em',
            height: '17.5em'
        });
    }

    #handleCellMerge(){
        this.#jspreadsheet[0].setMerge(false);
    }

    #showingFullscreen = false;
    #handleFullscreen(){
        this.#showingFullscreen = !this.#showingFullscreen;
        this.#jspreadsheet[0].fullscreen(this.#showingFullscreen);
    }

    #applyStyle(property, value){

        const cellStyles = {};
        const cellNames = this.#jspreadsheet[0].getSelected(true);
        if(cellNames.length === 0){
            return;
        }

        // Prepare JSON for changed cells
        cellNames.foreach(cellName => {

            const cell = this.#jspreadsheet[0].getCell(cellName);
            const existingValue = cell.style[property] ?? '';
            const newValue = String.trim(existingValue.includes(value) ? existingValue : `${existingValue} ${value}`); // ensure existing settings are maintained

            cellStyles[cellName] = `${property}: ${newValue}`;
        });

        this.#jspreadsheet[0].setStyle(cellStyles);
    }

    #clearFormatting(){

        const cellNames = this.#jspreadsheet[0].getSelected(true);
        if(cellNames.length === 0){
            return;
        }

        this.#jspreadsheet[0].resetStyle(cellNames);
    }

    static #updateToolbarItemState(item, worksheet, property, value){

        const cell = worksheet.selectedCell;
        if(!cell || cell.length < 1){
            return;
        }

        const cellObject = worksheet.records[cell[1]]?.[cell[0]];
        if(!cellObject || !cellObject.element){
            return;
        }

        item.classList.toggle('selected', cellObject.element.style[property].match(`/\b${value}\b/`));
    }
}
