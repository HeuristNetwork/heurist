# Ch 04: Data entry

*Documentation rédigée le XX/XX/XXXX par Y mise à jour le 25/06/2026 par Oanez Hélary*

When you create or edit a record it opens automatically in **data entry** mode. It is a form where the fields to fill are specific to each **entity type** and the values given to the fields change for each **record**.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/eZGimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/eZGimage.png)

<p class="callout info">The data entry form is also a data structure modification form - click **Modify structure** at the top (available to database adminÍstrators only). This allows direct modification of the structure for the record type being edited so that the changes can be tested as you work. See later, and the following chapter.</p>

---

## 1. Opening and Navigating Records

### 1.1. New Record

To create a new record and fill its data entry form, you can click the <span style="color: rgb(132, 63, 161);">\[New\]</span> button. The type of the record you add by doing so is indicated in italics under "New". It will be the same type as the last record you added. To change it, just stay over the button without clicking it : a slide tray appears and allowS you to click the correct **record type** (entity type).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/m1uimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/m1uimage.png)

Another way to add new records is with the \[Populate\] menu. See chapter 6 for further details.

### 1.2. Existing Record

To edit an existing record, you first need to find it. This can be done with the <span style="color: rgb(132, 63, 161);">\[Explore\] </span>section. You can access it by clicking on the Heurist logo or on the button in the left menu. See chapter 7 for further details

.[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/kmQimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/kmQimage.png)![](https://heurist-doc.huma-num.fr/uploads/9368862e-047c-4d9e-9fd3-343cf140929d.png)

Double-click on the record you want to edit, or click on the pencil icon![](https://heurist-doc.huma-num.fr/uploads/dcf34fac-6cd7-4611-806e-99422aaef225.png)or new tab icons![](https://heurist-doc.huma-num.fr/uploads/28cb6716-644d-4acb-97dc-15d0b136d1c1.png)which appear when you roll over it in the results list. You can also click the pencil icon on the Record tab in the righthand pane or wherever it is used to view information on a record.

## 2. Layout of the Data Entry Form

The Data Entry form allows you to edit the record you're consulting and its metadata (\[Record Summary\]). It also give you easy access for editing the structure of its record type (\[Modify Structure\]).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/7V6image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/7V6image.png)![](https://heurist-doc.huma-num.fr/uploads/27a5f4b5-b954-4910-ad96-e08f6c0f865c.png)

The heart of data entry is the form (lefthand panel) which allows you to enter or correct the data values of your record.

To the right of the form, there is an expandable panel with metadata about the record.

At the top of the form are some buttons, either related to the record type <span style="color: rgb(0, 0, 0);">(</span><span style="color: rgb(132, 63, 161);">\[Modify Structure\]</span><span style="color: rgb(0, 0, 0);"> and </span><span style="color: rgb(132, 63, 161);">\[Constructed title\]</span><span style="color: rgb(0, 0, 0);">) </span>or to the display of the form and its data.

Finally, two horizontal bands frame the windows : they govern the window itself and the interactions the latter allows with the database. We will examine each of the components of this form in turn.

### 2.1. Top and bottom bands

#### 2.1.1. Top band

The top band gives a summary about the record : its record type, unique ID number for the database, and its **constructed title** (a title constructed from the data in the record used as a shorthand identifier for the record in lists and other output).

On the right side of the top band, there are <span style="color: rgb(132, 63, 161);">\[Fullscreen\]</span> , <span style="color: rgb(132, 63, 161);">\[Standard\] and \[Small\]</span> buttons : the first one expands the window to near the maximum available, the others center smaller views of it. When screen scaling is changed, the form automatically resizes to keep the controls onscreen; unchecking the autoresize checkbox disables this behaviour so that you can resize the form the way you want it.

#### 2.1.2. Bottom band

At the left of the bottom band are the navigation controls. If the record has been opened from a set, you will have the option of stepping to and fro through it (the order is determined by the filter applied to reach the data, the order is often reverse chronological - most recent at start - or alphabetical by constructed title). If any change has been made, you will be proposed to save the changes before moving to the next of previous record.

The <span style="color: rgb(132, 63, 161);">\[Dupe\]</span> button will create an identical duplicate of the current record, with a different ID.

The <span style="color: rgb(132, 63, 161);">\[New\]</span> button will create a new blank record of the same type as the one you are editing. If any change has been made on the source record, they will be saved automatically.

On the right are the <span style="color: rgb(132, 63, 161);">\[Save\], \[ \[Save and close\], \[Close\] </span>and <span style="color: rgb(132, 63, 161);">\[Cancel</span> buttons.

<p class="callout info">Some buttons are disabled if no changes have been made to the data, but even when apparently disabled the <span style="color: rgb(132, 63, 161);">\[Save\]</span> button can be clicked to update the record title or the personal data which do not trigger the changed data flag.</p>

### 2.2. Record type related buttons

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/aKJimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/aKJimage.png)![](https://heurist-doc.huma-num.fr/uploads/f7bce0ad-9234-47db-a572-345d6c919cdd.png)

In the top left corner are the icon and name of the record type to which the displayed record belongs.

#### 2.2.1. Modify structure of the record type form

If you are an adminstrator you will see the <span style="color: rgb(132, 63, 161);">\[Modify Structure\]</span> button which allows you to modify the fields of the record type (affecting all records of that type). A new panel will open on the left with a treeview list of all the fields for a record of this record type, synchronised with the Data Entry form on the right. Changes in the tree will be immediately carried through to the form on the right.

<p class="callout info">This is an extremely powerful function, as it allows you to modify the structure of your database on the fly without affecting existing data (other than intentional deletion of fields and associated data, which comes with adequate warnings). Fields can be added, renamed, reorganised, grouped under headings and to some extent field type changes are permitted (without loss of data).   
  
The numbers next to the tree show how many times a field has been used; this is particularly useful when importing legacy data to identify little-used fields which one may wish to remove or combine with other fields.   
  
The tick and crossed-out circle icons allow one to open a new browser window for all the records with / without the given field.</p>

See chapter 5 for a detailed discussion of structure modification.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/D5Simage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/D5Simage.png)![](https://heurist-doc.huma-num.fr/uploads/50cb926d-1385-40e1-bf45-1b39110d81cc.png)

In structure modification mode <span style="color: rgb(132, 63, 161);">a</span> gear icon appears at the left of each field. Rollover displays a short menu of frequently used changes. Clicking on it allows you to edit the definition of the field in question.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/rl1image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/rl1image.png)

<p class="callout info">Structural changes will be applied to the entire record type, thus modifying the structure of all records for that type. Values entered in the form relate to the current record and can be saved exactly the same way as in standard data entry mode. </p>

#### 2.2.2. Modify the constructed title

Click the gearwheel left of <span style="color: rgb(132, 63, 161);">\[Constructed title\]</span> to modify the **title mask** for the record type.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/AEWimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/AEWimage.png)![](https://heurist-doc.huma-num.fr/uploads/f042a27b-b7e7-49dd-932f-51c1ca509b4d.png)

The title mask gives you a summary of the record content which is displayed in lists of results and where a record is referenced through a record pointer or a relationship marker. The form you get by clicking on <span style="color: rgb(132, 63, 161);">\[Constructed title\]</span> allows you to personalise it by selecting the fields which are concatenated to provide the title. See chapter 5 for detailed information on designing the constructed title mask.

### 2.3. Form options

Several additional options are displayed at the top of the form:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/Mnyimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/Mnyimage.png)

When checked <span style="color: rgb(132, 63, 161);">\[Show help\]</span> shows the **Help text** for each field, which ideally specifies what the field is for and if necessary how to enter the data in the field above it. This help text corresponds with the Description of the field entered when defining the field (and can be changed).  
   
The <span style="color: rgb(132, 63, 161);">\[Optional fields\]</span> checkbox allows you to show or hide optional fields in the form. Note that there are two levels of optional field - *Recommended* and *Optional*. Only the ones marked *Optional* are hidden by this button. The intent of *Recommended* vs *Optional* is to allow very little used fields (marked as *optional*) to be hidden for a less clutterd data entry form.

<span style="color: rgb(132, 63, 161);">\[Hide from public\]</span> : click on this to temporarily hide a publicly visible record from the public (this may be useful whilst data is being edited). When unclicked the record is again readable by anyone. This has no effect on recods which are not publicly visible.

The visibility of the record is indicated in the <span style="color: rgb(132, 63, 161);">\[Record Summary\]</span> (see 2.4), at the end of the record view on the right of the Explore screen (which everybody can see with the HTML link if the record is public), and indicated by a blue eye symbol on the left of the Explore view results list (if the symbol is crossed out and orange or red the record is not public, if it is red it is only visible to its owner/owner group).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/ADVimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/ADVimage.png)

<span style="color: rgb(132, 63, 161);">\[Refresh structure\]</span> : refresh the database structure cached in browser memory. This is sometimes reequired if modifications have been made to the structure and the modifications are not showing up properly.   
  
The constructed title can be refreshed by hitting Save even if the save button is greyed out (it is always available but is grey when no data on the form has been edited).

<span style="color: rgb(132, 63, 161);">\[History\]</span> : open the History section of the \[Record Summary\] (see 2.4). The history of changes to the record is displayed in the righthand panel, sorted by field or by date, and changes can be reversed individually,

<span style="color: rgb(132, 63, 161);">\[Template\]</span> : download a csv summary of the form for the record type with details about the fields and their accepted values, starting with the metadata values (the unique record ID, record URL, modification date rec\_Tags : the tags attributed to the record) which are automatically included in all record types .For use in offline or highly repetitive data collection using a spreadsheet. Lists of terms can be used to control data entry (requires setup in the spreadsheet). Data can be imported back to Heurist with Import &gt; Delimited text / CSV.

<span style="color: rgb(132, 63, 161);">\[Create ticket\]</span> : open a form to report a bug

### 2.4. Record Summary

On the right side of the form is a tab titled <span style="color: rgb(132, 63, 161);">\[Record Summary\]</span> giving several pieces of information relating to the data but distinct from the values which compose it. The righthand panel is organized in seven parts: general information about the record and six sections in accordion-style: Private; Tags; Linked records; Scratchpad; Discussion; History.

#### 2.4.1. General information

Opening the right side panel shows the record type of the record. Click on it to change it. The values of the previous fields will be relocated in other fields (for example the value of the field "Family name" will be assigned to the field "Title") if the field of the source record type is not in the record type of destination.

Under the name of the record type are indicated the record access and ownership. By default, the record is viewable by any logged-in user and the owner is the one who have created it. The later can change ownership and visibility of the record by clicking on the pencil icon.

- Ownership can be reattributed to "Any logged-in user", everyone, a specific user, or a specific workgroup (about workgroups, see chapter 10)
- Visibility can be changed to be the same as the ownership, "any logged-in user" or public (everyone can access it)

Under access and ownership are :

- the name of the person who has added the record
- the date of creation
- the date of last update

Those cannot be changed (except for the third one which changes automatically when the record is edited).

#### 2.4.2. Private

This section concerns the management of the record by the logged-in user. It contains two parts who can be edited using the pencil icon.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/7OYimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/7OYimage.png)

**Bookmarks** : this part is personal and cannot be consulted by other user. It allows you to define a password reminder, to rate the record and to write personal notes. Writing something in this section will trigger the bookmark icon, which will appear orange in the database. If you have write a password reminder, a little key will show as well.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/p2Gimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/p2Gimage.png)

<p class="callout warning">The content is not encrypted. Do not enter important passwords verbatim, as the security on on this data is basic. We suggest using a prompt whih is meaningful only to you, rather than an actual password.</p>

To remove the bookmark, go to the result section, select the record, click <span style="color: rgb(132, 63, 161);">\[Selected\]</span>, then unbookmark it. It will remove the bookmark itself as well as its content, the tags of the record and the password reminder.

The Data Entry form doesn't allow you to unbookmark a record, only to clear the content of the bookmark if you created one prior. Note: The bookmark's icon doesn't appear anymore in the later version of Heurist.

**Reminders** : allow the setting of immediate and periodic reminders to either an individual user, a workgroup or specific email addresses. The minimum frequency is daily, but monthly or yearly might be more appropriate.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/dsaimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/dsaimage.png)

#### 2.4.3. Tags

Tags are a controlled list - they can be selected from an established list by typing three or more letters. New tags are added simply by typing them. Tags can be multi-word and are not case sensitive. Tags can be either personal or shared with members of a Workgroup. Once confirmed an existing tag can be found by typing three or more letters.

<p class="callout info">Tag retrieval functions are rather limited (tag:eat will find anything with"eat" in it; tag=eat will only find the word Eat or eat) and they cannot be used in facet searches, crosstabulation, linked open data, or organised hierarchichally. We therefore recommend setting up any controlled categorisation using Term list fields which have many more retrieval and organisational functions. </p>

Note: Tagging a record creates a bookmark on that record.

#### 2.4.4. Linked records

This section shows any records which have record pointers or relationship markers connecting to the current record. The listing is clickable so that one can navigate either to the linked record or to the relationship record linking the two records.

Note: The indenting is purely due to the length of the relationship terms – it has no hierarchical significance.

#### 2.4.5. Scratchpad

The Scratch space section is merely a text field which can hold data until it is organised. It is saved as part of the record but it is not accessible in any way except as a cut-and-paste space during data entry.

#### 2.4.6. Discussion

This is a deprecated function which is not expected to be resurrected.

#### 2.4.7. History

Click on <span style="color: rgb(132, 63, 161);">\[History\]</span> on the main form for the record to retrieve its history. It show the changes done to the record and allows to revert them by checking the version you want to keep. The user who made the changes is identified by their ID number. You can bulk check by modification date.

### 2.5. Record form

The form body contains all the values that make up the record. Depending on the **record type**'s structure, the fields may be divided into different tabs (these are purely for organizational convenience; they do not change the data in any way). The different fields of the record type are then displayed one after the other, along with their corresponding values for that record.

![](https://heurist-doc.huma-num.fr/uploads/3913c752-9af9-4b54-aa83-1ce3608a9b56.png)

<p class="callout info">you can tab from field to field during data entry</p>

#### 2.5.1. Field categorization

Fields can be required, recommended, or optional.

- **Required** fields are bold and red. The form cannot be saved until they are completed.
- **Recommended** fields are bold and blue. They will always be displayed in the form.
- **Optional** fields are blue and can be hidden by unchecking "optional fields".

<p class="callout info">If you really must save a record even though you have not completed all the required fields, you can click Modify Structure (at the top of the form). It will ask if you want to save the data - reply Yes. Althogu you are now in Strucute mode, you can simply exit nd the data will have been saved. It will show up as an error in Admin &gt; Test integrity, but it will not cause a problem (other than that it is not there when it is meant to be)</p>

#### 2.5.2. Field behaviours

As you roll over a data field you will see a number of icons at the beginning or the end of the field.

- ![](https://heurist-doc.huma-num.fr/uploads/deeb3543-f7a0-495a-9f94-330ba69572fc.png) clear (delete) the value
- ![](https://heurist-doc.huma-num.fr/uploads/78256baa-fa48-4f62-ba85-2be78e688a55.png)hide (currently everybody can see the value) or![](https://heurist-doc.huma-num.fr/uploads/b5f0a757-0c7b-4bf0-91b1-31647e4f609c.png)show (currently only the registered users can see the value) the value to public. You can show a record to public (see 2.3) but hide some of the values of it by doing so.
- ![](https://heurist-doc.huma-num.fr/uploads/b8345cf5-360f-47b5-ae56-84beb73212cd.png)open the vocabulary editor (directly at the vocabulary used by the field). Allowing you to act (add, edit, creating sub-term, merge, rearrange, delete) upon the terms it contains
- ![](https://heurist-doc.huma-num.fr/uploads/8c0ceb5e-b364-442b-931a-3153bd01b5eb.png)add new term to the list from where the value is taken
- ![](https://heurist-doc.huma-num.fr/uploads/0e785009-ccbf-46d1-89f4-79928dcd82fc.png)add a value to the field. It is to the left of the field, only if it can take more than one value
- ![](https://heurist-doc.huma-num.fr/uploads/5acf146e-0c26-422d-b078-7c9debc66bdf.png)drag the value up or down. Allows reordering the values of a multi-valued field
- ![](https://heurist-doc.huma-num.fr/uploads/72e95229-5b3f-4f42-95ce-ac8c27e200ad.png)appears under the name of a multi-valued field after a reordering of values. Will undo it.
- ![](https://heurist-doc.huma-num.fr/uploads/d926c4b3-e93b-4cb6-a48d-8bc528d5b679.png)show calendar to select a date. It remembers the last date entered to minimise navigation. However, if you wish to skip to a different period or enter a historic date you may type the whole date with dashes, or simply type year and month or just year. If you then select he calendar icon it will jump to the appropriate year and month.
- ![](https://heurist-doc.huma-num.fr/uploads/3d90a63c-6b0d-47d1-b4c9-7e771030fb10.png)brings up a more comprehensive date setting with several tabs (see 3.2.1.)
- ![](https://heurist-doc.huma-num.fr/uploads/4f3d2451-cb6b-43ce-8078-f9d73aeaf04b.png)add a picture by taking it with with the camera on the device you are using
- ![](https://heurist-doc.huma-num.fr/uploads/6c605aec-245f-4c51-8551-2ea24ede74ad.png)edit image metadata

## 3. Field Types

Not all icons appear beside each field, as the actions they trigger isn't always expected. The data entry form is designed to gather data in a structured format. While designing the database (see chapter 5) you specify the required data type for each field :

- Dropdown (terms, may be hierarchical)
- Numeric (integer or decimal)
- Text (single line text)
- Memo text (multi-line text, html or code)  
      
    **More complex fields**
- Date / temporal *More complex fields with specific behaviours*
- Geospatial *Used to record locations/areas and build maps*
- File or media URL *Used for images, audio, video, 3D, and other files* (can be on a remote server)  
      
    **Linking fields**
- Record pointer / Foreign Key  } *These fields are the key to linking records*
- Relationship marker }

### 3.1. Simple type fields

**Numeric (integer or decimal)** A positive or negative number, with or without decimals. Non-numeric characters other than minus or decimal point are ignored.

**Text (single line)** A single line of plain text, typically used for names, titles and short descriptions. Use multi-line text for longer descriptions. Max 250 characters. If a text value starts with http:// or https:// it is treated as a URL and an *open in new window* icon will appear after the field in data entry mode, while it will appear as a hyperlink on the standard record viewer.

**Memo Text (multi-line or html)** A plain text field which can accomodate multiple lines of text. Use for longer textual content (drag and drop the bottom-right corner to expand the editor).

As this type of field deals with html, you can integrate other elements into your text, such as :

- Multimedia elements (pictures, videos, etc.). It will propose you to caption it.
- Hyperlink to be open in the current or a new window
- Link towards another record.

Offers four editors :

- **text**: write in plain text without formatting. If a wysiwyg field (next) is switched to plain text you will see the html tags embdded in the text.
- **wysiwyg**: What You See Is What You Get, interface with several button to format your text so you don't have to know html to create formatted text.   
      
    
    - We encourage you to explore the formatting options in the initial dropdown which provide both levevls of heading and specific formatting such as heading levels or bold font which are applied to highlighted pragraphs / characters.
    - Media files such as images can only be inserted through the use of the Media icon, as this ensures the image is stored somewhere (in the Heurist database or a remote repository)   
          
        [![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/y9Fimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/y9Fimage.png)

<p class="callout info">In order to link to another record in Heurist, you can simply enter the Heurist ID of the target record using the Record link in the toolbar; Heurist knows to recognise this as a link to the given record.</p>

- **codeeditor**: lays out the code with line breaks and coloured formatting designed to make code more readable. This makes it easier to write directly in a structured language such as xml or html, or to correct it.
- **table:** a simple tabular spreadsheet format. This does not have the capabilities of a full spreadsheet program, but allows simple tablular results to be stored, such as pollen data or categorised census data.

**Terms (Dropdown):** A flat or hierarchical list of categories, where the terms are drawn from a predefined vocabulary. Each field is based on a single vocabulary eg. countries, languages, source, condition, material, colour. A large number of widely used vocabularies are pre-populated. Terms can include a longer description, a standardised code, a semantic URI and an image for easy identification. Vocabularies can reference terms in another vocabulry to save duplication.

Using dropdown terms ensures standardisation of entries (e.g., avoiding inconsistencies like "BC" vs "BCE") and vague descriptions (e.g. brown, dark brown, deep brown, red-brown, brownish, ...). New values can be added during data entry either through icons which appear at the end of the field when the cursor is over it (the + sign for immediate addition of a new term at the end of the vocabulary, or the gearwheel which opens the vacabulary editor for full control of position, hierarchy and other attributes).

Terms are used when the list is relatively static and there is no need to provide more detailed information such as spatial location, personal details, relationships other than hierarchichal or reflexive relationships. So team members,for which you simple need names, might be selected from a list of terms, whereas a database of historical figures will require attributes such as gender, birth and death dates and relationships, requiring individual data records.

### 3.1 Language translation

Multi-value text and term fields can contain values in different languages. For text fields the value is preceded by a language term (eg. FRE: ENG:) if it is in a language other than the default for the database. The languages offered are determined in Design &gt; Database properties in the Translation dropdown. Websites will fall back to the default language if no term or translation has been provided for a term or text.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/dg0image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/dg0image.png)

### 3.2. Special type fields

#### 3.2.1. Date / temporal

A calendar date with or without time of day. Whole years can be used. BCE dates are expressed as negative. Can also accommodate date range and uncertainty.

The date can be entered manually, with the calendar icon, with the \[range\] button, or with the range icon. The second line of the field allows to select directly yesterday's, today's and tomorrow's date in one click.

- **Entering the date manually** :  
    You can write the date in the field using the yyyy-mm-dd format. You don't have to write the whole date until the day's number.
- **Using the calendar icon** :  
    The calendar automatically open on the last date entered. You can start writing the date manually and then select the day on the calendar to fastering the process.  
    You can click \[clear\] to reset the date you started entering, or \[Today\] to jump to today's date and navigate from there.
- **Using the \[range\] button or the range icon** : for date estimation.

<p class="callout info">If the purpose is to obtain a date range, you should use two fields : Start date and End date, which will give you two values. Both of them are date field type. Using only one date field will provide only one value. Thus the range function of date type field is useful for indicating a date whose accuracy is not certain. </p>

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/6nZimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/6nZimage.png)![](https://heurist-doc.huma-num.fr/uploads/c5a1fb01-0231-49de-b0e4-7528aa35db66.png)

**Simple Date** : for a single date. To use to specify the degree of certainty about the date (exact, approximate, before, after), the time of the event, the type of determination of the date, the calendar, and to add comment about it.

**Simple Range** : for setting a estimation of date based on two other (earliest possible and latest possible). Allows you to precise the probability curve (flat, central, slow start, slow finish), the way the estimation had been made (attested, conjecture, measurement), to precise the calendar and to comment the date.

**Fuzzy Range** : same as **Simple Range** except that the certainty is modulated as the beginning and end date of reference are subdivided in "not before/after" (Terminus Post Quem, Terminus Ante Quem) and "probable begin/end".  
  
[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/B59image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/B59image.png)

**Radiometric** : useful for radiometrics values. Can only be used to set a BCE (before common era) or a BP (before present) date. You can precise what is the standard deviation (Std dev) of the value, its positive deviation (pos dev)or negative deviation (neg dev). It is also possible to indicate the Lab Code of the sample used and if the date as been calibrated. The date can be commented.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/fJzimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/fJzimage.png)

#### 3.2.2. Geospatial (point, line, polygon ...)

A vector spatial object describing a location on the earth's surface. This field type is recognizable by its little earth icon.

Clicking on the field automatically open a map where you can set the location by using the search bar to select a place, by entering coordinates or by clicking on it after having selected a draw option (polyline, polygone, rectangle, circle or marker).

You can click and drag to navigate the map. There is buttons to zoom in and out, but you can also use your mouse's wheel. The map comes with several features.

At the left of the screen, you'll find :

- **Bookmarks** : you can bookmark places/areas on the map. You have to name your bookmarks. You can then find them by selecting their name in the dropdown. To edit or remove a bookmark, click at the left of the exit cross. A polygon or a circle cannot be used as a bookmark.
- **Drawing options** : Simple markers (record type icons or specified markers including cirlces and rectangles) can be used to indicate the place referenced by the geospatial field. Several icons at the left of the screen allow you to do so.
- **Editing layers** : @todo: *JE N'AI AUCUNE IDÉE DE CE QUE ÇA FAIT*
- **Create new map document** : add a new record of type "Heurist Map Document" . Map documents allow you to set u pa series of map layters, data sources and styles to create a specific map representation. For more detail see chapter ??

<p class="callout info">Record types are composed of fields, which have a field type. For example, the record type "Place" contains several fields which have field types : Place name (text), Place type (dropdown), Country (dropdown), Location (geospatial), etc. A lot of record types and fields are already in the Heurist database (here, the geospatial field type is linked to record types that are present from the start into the database). We advise against deleting them.</p>

#### 3.2.3. File or media URL

A file such as a photo, video, PDF, scanned document, spreadsheet or XML, uploaded and stored in the database or a URL to a remote file or streamed content. This field type is recognizable by its file icon.

Clicking on the field will open a small windows which allows to choose between using a file already uploaded in the database (<span style="color: rgb(132, 63, 161);">\[Choose previously referenced file\]</span>), upload a new one (to Heurist or to external repository, but the later is depreciated), or use an external URL linking directly to the file. You then might indicate some metadata about the file : its name, copyright, copyright owner and visibility (public or logged users)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/vnJimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/vnJimage.png)![](https://heurist-doc.huma-num.fr/uploads/a3a0be97-d26c-45a1-aa4f-7987b5c37513.png)

### 3.3. Record linking type fields

These fields types create connections between the new record and other records of specified type or types (potentially including the same type as the record you are editing).  
There are two kinds of record linking field type :

- **record pointers** : these simply add a direct link to a particular record (equivalent to a foreign key in conventional relational databases) as a value in the record. The target record type(s) allowed are defined by the record pointer settings;
- **relationship markers** : these add a new *Record relationship* record linking the current record with another record. The target record type(s) and types of relationship allowed are defined by the relationship marker settings.

In both cases the link will appear in the network view (see chapter 8b) and if the target record is not yet in the database, the field will allow you to create new records (see chapter 5).

**Record pointer / Foreign key** A simple connection to another record, normally constrained to specific target record type(s).

- Use where the field represents a direct connection and is permanent eg. parent, author, component, place, period.
- Record pointer fields allow a new record to reference other records of specified type which contain sets of related information, often components of the parent record, eg. a ship's captain, a person's father, etc. The referenced record may be an independent entity (eg. place, publisher, person, work) or group together related information such as the attributes of a person or object, a set of attributes which apply for a specified time period, or the attributes of some part of an object or for a particular type of object.
- The type of relationship, however, is implicit in the field name - father, mother, service, education, place or component all imply a fixed relationship to the parent entity - <u>but not otherwise recorded</u>.
- Typically, selecting the field opens a list of available values, comparable to a dropdown field, except that the options are existing records instead of terms from a vocabulary.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/XGjimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/XGjimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/f3eimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/f3eimage.png)

**Relationship marker** A more complex connection which allows specification of relationship type and period of validity.

- Use where there are numerous possible connection types and/or connections have a time span eg.roles in an event, social relationships, ownership, marriage, address.
- Relationship marker fields create a connection between two entities with an explicit relationship type (selected from a dropdown), as well as a date range and other contextual information.
- They are particularly useful when there is a large list of potential relationships, such as roles of actors in an event, interpersonal relationships, stratigraphic relationships and so forth.
- Relationship marker fields look like a composite field in the data entry form but, rather than creating an attribute attached to the record, they create a separate relationship record which can carry significant extra information about the relationship.
- Filling this field will require to specify the relationship type and the target record. To ad additionnal informations, click on \[Edit attributes\]. You'll then be able to add start and end date of the relationship, a description, commentaries and title.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/btZimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/btZimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/icpimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/icpimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/T6Himage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/T6Himage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/gnuimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/gnuimage.png)

#### **Child record pointers**

@TODO - needs a great deal more explanation

<span style="color: rgb(0, 0, 0);">Child record pointer fields will be displayed with a quick search ‘dropdown’.</span>

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/vFvimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/vFvimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/u7Wimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/u7Wimage.png)

#### Calculated fields

Any field can be made a calculated field by defining a formula to be used. The result can be made read-only, so that the result of the calculation is retaiend, or it can be editable, allowing the user to change the result after it has been calculated.

@TODO - needs a full explanation

## 4. Optimising Forms for Usability

The few extra minutes you will spend ordering the fields in each record type, splitting them up into sections with section headers, and setting the basic parameters of requirement, repeatability and field width, will make all the difference to ease of data entry and the way you—and other users—feel about entering data.

- Make **informative field names**. For example "Location of meeting" rather than simply "Place", or "End date" rather that "End".
- **Use tabs and dividers** to break the data up into logical groups.
- **Set field lengths appropriately**. Set single line text fields to a length which will fit a normal value, as they will automatically expand as you type or if the value exceeds the indicated length.
- Think about **which fields should be Required, Recommended or Optional** (use for fields which are rarely filled in).

Keep all of this in mind while structuring your data, which is the subject of the next chapter.