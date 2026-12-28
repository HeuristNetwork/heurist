# Chapter 5 ChatGPT first version

# Chapter 5. Modifying record structure and connections

### Background

One of the great advantages of Heurist is that you do not have to settle every aspect of a data model in advance. In fact we encourage you to start with the easiest and most obvious elements and then iteratively develop the structure while entering real data. In Humanities research, where sources often reveal unexpected categories, connections and exceptions, this iterative approach is particularly useful.

<p class="callout info">In Heurist you can modify the database structure continuously without rebuilding the database or reprogramming the interface.</p>

##### Example

Suppose you are cataloguing paintings and discover that several artists worked on the same painting. Initially your **Painting** record type contains an **Artist** field (a record pointer) pointing to a Person record. You then realise that paintings can have multiple artists, so you can change this field to repeatable, allowing several artists to be listed.

If you then discover that some artists are in fact **Collectives** (eg. Workshop of da Vinci) and not **Persons**, you can have the **Artist** field point to **Persons** OR **Collectives**, and the list of artists can be a mixture of the two types (eg. da Vinci and Workshop of da Vinci).

If you also need to define the role of each artists eg. who designed the composition (da Vinci) and who painted the background (Workshop of da Vinci), you might add a way to describe each artist’s contribution (see section 5.6).

All these changes can be made via the **Modify structure** link at the top of the data entry form, shown by the arrow in the image above.

##### Developing a new database

A useful way to develop a database is to:

1. Start with a small number of suitable record types, using existing definitions wherever possible (every new database includes around 80 pre-defined record types which can be used and adapted through Modify structure);
2. Enter a representative record, including its connections to other records (in Heurist the relational connections so essential in the Humanities are simply defined through special connection fields which require no special technical knowledge);
3. Enter additional records which may be less straightforward in order to push the envelope and detect weaknesses in your structure. Examples might include records with uncertain dates, items with multiple creators with different rôles, objects with uncertain provenance, or diverse objects with distinct sets of attributes such as different architectural elements;
4. Continue to refine and add tabs and ordering of fields, the fields themselves, vocabularies, help texts, and the constructed title of records. A detailed discussion of each of these follow in this chapter.
5. Keep entering records, modifying structure as you go along until the final design settles down. But that doesn't mean you can't add a new field or new connections 5 years down the track when research needs change.

#### What is database structure?

The structure of a Heurist database consists of the following elements. It is important to clearly understand these terms, particularly the different between a record and a record type.

- **Records:** A set of database records which describe a particular real or conceptual entity (eg. a person, place, institution, period, structure, document, illustration, object, epidemic, idea etc.);
- **Record types:** Records belong to a **record type** which defines how entities of that type are described and connected;
- **Fields:** Each record type is defined by a specific list of fields. Fields include single line and long (memo) texts, numeric values, categories (hierarchical vocabularies), dates, geographic location, URLs, calculated fields and files (often images);
- **Connections:** These are defined through two special field types which provide all the functionality of a relational database without the complexity : 
    - *record pointers*, which are a directional link from one record to one or more other records eg. a book to its authors, a person to their library loans, a manuscript to its illustrations, an event to its participants;
    - *relationship markers*, which are bidirectional links providing additional data about the linkage such as the rôle or type of relationship, forward and inverse relationships, strength and applicable dates.

When we speak of <u>modifying the structure of a database</u> we mean the addition of new record types and the modification of existing record types (by adding or modifying the fields which define them, including the fields which define their connections to other record types). Unlike a conventional relational databases you deal only with the record types which represent the entities that you study; everything else is taken care of for you behind the scenes.

With the exception of adding a new record type through Design &gt; Record types, almost all structural modifications can be carried out directly via the Modify structure button on the data entry form so that you can immediately see how your data fits with the structure you are developing (this is far better than creating a structure in the abstract removed from the actual data you are recording) :

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/NUpimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/NUpimage.png)

You will see your data entry form with a tree view of all the fields on the left, and cogwheel items next to every field. You can still continue editing the data (for the current record) while modifying the structure (for all records). This mode therefore allows you to dynamically change structure while working with real data.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/Ty7image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/Ty7image.png)

<p class="callout info">Adding tabs and headings, reordering fields, changing field names and descriptions or editing labels makes absolutely no difference to the data stored in the database (you are simply changing the human-readable labels for internally stored codes).   
  
We therefore strongly encourage you to experiment repeatedly to make the layout of the form as convenient as possible, and even to change it from time to time when the emphasis of your recording shifts to different data fields eg. when revisiting a lot of existing records to add further data. </p>

<p class="callout warning">Keep in mind that, while editing the value in a field only affects the particular record you are editing, **changing the structure of a record type affects all records of that type**, not just the record you happen to be editing. On a shared database make sure that your changes will not upset other contributors.</p>

##### <span style="color: rgb(149, 165, 166);">Saving incomplete data</span>

***Advanced topic***

<span style="color: rgb(149, 165, 166);">Shifting to Modify structure mode will save the record data without checking it for validity (since we check the validity AFTER the structure is changed). This can be used as a trick to temporarily save an incomplete record, but you should use Admin &gt; Test integrity to check for any records which have been incompletely described. Incomplete records do not cause Heurist any problem, it is just that data which should be there is missing so counts, record titles or formatted output could be affected.</span>

##### <span style="color: rgb(149, 165, 166);">Base fields - the way fields are shared across record types</span>

***Advanced topic***

<span style="color: rgb(149, 165, 166);">TODO: move later</span>

<span style="color: rgb(149, 165, 166);">The same field can be used in many different record types. For instance, almost all record types share a simple text field which is used as either the title (of a book, a painting, a lecture, ...) or the name (of a place, a person, an organisation, ...). Other common shared fields are a short summary or description; date, start and end date, geographic location and so forth. When records share a field they are using what is called a </span>**base field** <span style="color: rgb(149, 165, 166);">which sets the basic characteristics of the field - the type of field, and the vocabulary and target record types where applicable. When you create a completely new field you actually define a new base field and the specific names and labels you give your new field provide the default values for the name, help text and description if tht base field is reused by another record.</span>

Open **Design → Base fields** to manage these underlying definitions directly; the structure editor's **Edit definition** normally modifies the field's use in the current record type. The option **also change base field name and help** updates the defaults in the base definition, but does not rename or rewrite the help of other already configured local uses.

The internal ID identifies the definition within a particular database. A concept code identifies its origin, which helps recognise shared definitions across databases; do not assume that equivalent local IDs on two databases signify the same field. Preserve the purpose of established definitions, particularly system definitions used for specific functions. See Chapter 3 for concept IDs and section 5.8 for reusing structures from other databases.

<span style="color: rgb(149, 165, 166);">Each record type is then free to modify those characteristics which are not fundamental to fit with the use it makes of the base field - the name of the field, the help text and description, whether repeatable and required and some other display characteristics. </span>

<p class="callout warning"><span style="color: rgb(149, 165, 166);">Note that changing a base field type (only limited changes are permitted), its vocabulary or target record types will affect any record types with fields which are based on it. If you edit them make sure that it does not mess up other record types you are using. It is a good idea to run Admin &gt; Check integrity after changing a base field to ensure that existing data does not conflict with new settings. </span></p>

## 5.1 Open the structure editor

When developing a database, start with a real example. Create a new record or open one for editing, then click **Modify structure** at the top of the form. You can continue entering data while you adjust the fields and layout.

You need appropriate database management privileges to change the structure (see [Chapter 10: Administration of databases](https://docs.heuristref.net/books/understanding-heurist-2026-vsn-7/page/ch-10-adminstration-of-databases) for workgroups and permissions). If the Modify structure control is unavailable this most likely reflects your defined rôle (member rather than administrator)

Note that, when switching to structure modification, Heurist saves the current record without validating it. The form can be closed if there are no further modifications, but it cannot be saved with further changes until it passes validation. Invalid records can be identified and fixed at a later date using Admin → Verify integrity (invalid records will not in themselves cause a problem, but could affect counts, titles or report output).

### Find your way around a large form

<span style="color: rgb(68, 68, 68); background-color: rgb(255, 255, 255);">The example below shows a complex form with 12 tabs and nearly 150 fields, before cleanup, imported from a legacy database. The navigation tree on the left is synched to the fields in the form so that one can navigate in either the tree or the form, and move or delete fields from the tree. The form is updated immediately. The tree also shows details of the field on hover (full description, base field name and internal codes).</span>

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/LUzimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/LUzimage.png)

`<span class="editor-theme-code">TODO: <add illustrations></span>` 1. MBH or similar form 2. **Annotated screenshot** — Show the structure editor with one field selected in the tree and its counterpart highlighted on the form. Keep the tabs and panel divider visible.

##### **Navigation panel**

<span style="color: rgb(68, 68, 68); background-color: rgb(255, 255, 255);">The navigation tree is particularly useful for cleanup of legacy data (or for self-criticism!) as it shows how many times each field has been used in records of the current type. This allows one to spot unused or nearly unused fields. The icons following the count (tick and slash) then lead to a search for all the records with the field and without the field respectively, allowing immediate verification and correction.</span>

**Options (above the tree)**

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/jg8image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/jg8image.png)

**&lt;&lt; chevrons** - clicking on the chevrons will shrink the navigation panel, but you are still in Modify Structure mode. The chevrons will reverse to **&gt;&gt;** which allows you to reopen the panel;

**Update Counts** refreshes the usage counts shown on the right of each field in the tree. If the record type has more than 100,000 records, you need to click this button to show them;

**Export fields as CSV** : gives a list of fields with their parameters and usage count in CSV format.

```
"Field name","Field type","Multivalue","Requirement","Usage count"
"Person H-ID","Built-in","Multivalue","Required","N=273"
"Gender","Terms list","Single","Optional","N=246"
"Role","Terms list","Multivalue","Optional","N=263"
"Start date","Date / temporal","Single","Optional","N=198"
```

There is a **Template download** link towards the right of the data entry form which downloads a CSV file which can be opened in a spreadsheet to use as a base for data collection.

##### Rearrange fields

Drag fields in the tree to change their order or move them between tabs. Dragging a heading will also move all the fields underneath it.

<span style="color: rgb(0, 0, 0); background-color: rgb(255, 255, 255);">Note that all fields, including hidden fields, appear when in Modify Structure mode, since otherwise there would be no way of resetting their status or deleting them.</span>

##### <span style="color: rgb(0, 0, 0); background-color: rgb(255, 255, 255);">View usage</span>

<span style="color: rgb(0, 0, 0); background-color: rgb(255, 255, 255);">Each field shows how often it is usd and provides links to see which records use the field and which do not.</span>

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/HxYimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/HxYimage.png)

Usage counts are especially useful after importing a legacy database or reviewing a template. A rarely used field is not necessarily unnecessary: it may record significant exceptions. Look at the actual records returned by the tick before deciding whether to hide, repurpose or remove it.

- Each field in the tree shows:
    - the field name;
    - the number of times that this field is used in this record type (multiple values are counted, it is not just the number of records which use the field);
    - the tick icon opens a search on all records using that field;
    - the cross-out icon opens a search on all records <u>not</u> using that field;
    - On hover, you see the internal code, concept code and description of the field:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/k4Ximage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/k4Ximage.png)

## 5.2 Choose and add fields

The gearwheel icon left of each field displays a small dropdown on rollover:.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/Cpuimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/Cpuimage.png)

The bottom section allows rapid adjustment of field width, requirement and repeatability (multiple values in one field). By default new fields are set to *Recommended*.

<table id="bkmrk-menu-optionwhat-you-"><colgroup><col style="width: 188px;"></col><col></col></colgroup><tbody><tr><th>Menu option

</th><th>What you can do

</th></tr><tr><td>[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/61Rimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/61Rimage.png)**Edit definition**

</td><td>Access to all the settings associated with an existing field – its name, help, width and height, requirement, repeatability, vocabulary, target record types and more.

</td></tr><tr><td>**+ field**

</td><td>Insertion of new fields (which may re-use fields from other record types or create a completely new field).

</td></tr><tr><td>**+ connection**

</td><td>Insert the connection field types (record pointers and relationship markers). It exists to encourage users to think about, and use, these very useful functions.

</td></tr><tr><td>**+ tab or heading**

</td><td>Insertion of new structural and layout elements such as tabs and dividers within tabs (these are shown as expansible sections in the navigation tree and may be dragged to move blocks of fields associated with them).

</td></tr><tr><td>**+ explanatory text**

</td><td>Insertion of a non-editable block of text which can be used to provide instructions or make notes on record structure changes which are needed (it will appear on every record). It has a title, which appears even if help is off, and a body which appears only if help is on.

</td></tr><tr><td>**+ sub-record**

</td><td>Designate a set of fields to be transferred to a new record type, linked to the current record type by a child record pointer field. The data are then transferred and linked for all records. Read §5.6 before using this option.

</td></tr></tbody></table>

### Adding fields - preliminary considerations

The + field entry pops up the following form. The top section re-uses existing fields while the bottom section creates entirely new fields (which you can later re-use as existing fields in other record types).

We will first discuss the sorts of choices to be made when adding fields.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/W2Eimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/W2Eimage.png)

#### Choosing field types

Think first about how you will search, sort, analyse and display the values, and whether the same piece of information needs to be reused elsewhere. Prefer the type which reflects the meaning of the information, rather than the way it happened to be written in a spreadsheet or catalogue.

<table id="bkmrk-what-you-want-to-rec"><colgroup><col style="width: 202px;"></col><col style="width: 131px;"></col><col style="width: 397px;"></col></colgroup><tbody><tr><th>What you want to record

</th><th>Field type

</th><th>Examples

</th></tr><tr><td>A short name or identifier

</td><td>Single-line text

</td><td>Names, titles, accession numbers mixing text and characters (preserves leading zeroes). URLs (strt with https://). Limited html formatting.

</td></tr><tr><td>An extended description

</td><td>Multi-line text (aka. memo field)

</td><td>Original text or catalogue entry, summaries, notes, web page content, comptuer code. Up to 64K per value but can be repeated for longer texts.

</td></tr><tr><td>A choice from a controlled vocabulary

</td><td>Terms list

</td><td>A categorisation such as style, material, size range, period, century. Can be hierarchical.

</td></tr><tr><td>A year, date or time range

</td><td>Date / temporal

</td><td>Any form of modern or historical date eg. date of recording, date of a historical event, up to millions of years. Can represent uncertainty, fuzzy limits and date ranges.

</td></tr><tr><td>A quantity you will compare or calculate with

</td><td>Numeric

</td><td>Length, width and height of objects, page numbers, population count, financial transaction amounts. Can be integer, decimal or float.

</td></tr><tr><td>A reference to a record describing another entity

</td><td>Record pointer

</td><td>Authors, publishers, sources, documents, collections, sites, addresses etc. where a text or object is referenced or located.

</td></tr><tr><td>A location or geographical extent

</td><td>Geographic field

</td><td>The mappable location or extent of a find spot, site, event, institution or adminstrative area.

</td></tr><tr><td>A digital image, document, sound or other file

</td><td>File / media field

</td><td>Digital photos, digitised manuscripts/pages, sound or video, spreadsheet etc. Can be stored in the database or referenced in an external repository.

</td></tr><tr><td>A connection whose meaning varies

</td><td>Relationship marker

</td><td>Marriage, ownership, master/pupil relationships, rôles in an institution or on a ship

</td></tr><tr><td>A calculation made from otehr fields

</td><td>Calculation (added to an existing field)

</td><td>Not a field in itself but a formula involving other fields which can be applied to create the vlue of a text, date, numeric, terms or record pointer field

</td></tr></tbody></table>

<p class="callout info">TODO: THIS DOES NOT REALLY BELONG HERE   
For a historical date, type the year in the date box to jump to that year before choosing a day from the calendar.</p>

**Text (single and multi-line)**

Use single-line text for values intended to fit on one line, including names, titles, identifiers and URLs (text beginning with `<span class="editor-theme-code">https://</span>` or `<span class="editor-theme-code">http://</span>` are automatically recognised as URLs creating a hyperlink).

A multi-line text field (often called a memo field) accommodates extended text and can include html formatting. It can also contain a small spreadsheet or code. The data entry form provides four editing formats - simple text, wysiwyg text, code editor and spreadsheet editor.

By all means use a text field to record a transcription of an original source, but avoid concatenating significant data into a single text field. For example, a paragraph containing a person's name, biographical dates and relationships is much less useful for searching and analysis than distinct Person fields and connections. Keep given and family names separate when it makes sense for the sources and naming practices (as is generally the case).

Multi-line text fields can also support the insertion of URLs and media when edited in wysiwyg mode - see the data entry chapter. A useful shortcut URL is simply to insert a Heurist record ID which will be interpteted as a link to the corresponding record.

Formatting within text fields should be restricted to a few words such as a name, it should not be applied to the whole field; that should be the rôle a a report format which will determine what style is used for the field for every record.

An accession number, telephone number or inventory code is a label, not a quantity, even when it consists of digits. Store it as text if it contains letters or punctuation, or leading zeroes (which would be removed from a number).

**Numbers**

Use a numeric field for measurable quantities. By default Heurist will store and correctly interpret integers, decimals and floats, but the data entry format can be constrained if needed. **Always** specify the units of measurements either in the field name eg. *Length (cm)* or at the very least in the description of the field. Numbers without units for dimensions, weights or currency are a frequent source of inherent error (data may be entered inconsistently) or later incomprehensibility (did they use pounds or kilograms; yards or metres; inches or cms; acres or hectares; GBP, new Francs or Euros?).

**Date / temporal**

Heurist's date field support contemporary dates with year, month and day, as well as historical dates which may only be known to the month, the year or a broader range, and archaeological or geological dates in the tens of thousands to millions of years. Positive dates are CE, negative dates are BCE, radiocarbon dates are (by definition) pre-1950. Other calendars are also supported.

TODO:

- Date ranges, different ways of representing
- Fuzzy start and end
- Different calendar and conversion
- Import and auto-correction of dates

**Term list / dropdown (see §5.5)**

A terms list is appropriate when values describe categories that can be defined once in a vocabulary.

TODO:

- Vocabularies - see more detailed discussion of vocabularies later??
- Adding terms
- Importing terms
- Hierarchical terms, importing, retrieval
- Terms as checkboxes/radio buttons
- Image terms
- Description and standard code
- Term translations
- Linked terms
- Relationship terms - see under relationship markers
- Checkboxes and radio buttons

**Record pointers (see §5.6)**

Use a record pointer when the value identifies an entity needing its own attributes and connections. For example, an object's material may be a term, while the organisation which holds it should usually be a record. If a digitised document needs its own metadata and connections, use an appropriate media record rather than merely recording a URL in text.

TODO:

- - Pointer mode
    - Child records
    - Filter browse list

**Relationship markers**

TODO:

**Files / media**

The *File* field type is a powerful tool for incorporating files (such as images, spreadsheets, video, audio and 3D models) both through upload to the Heurist database and through referencing stable external sources such as institutional databases and repositories eg. BnF Gallica, Zenodo, Nakala and others.

Files referenced by *File* fields, whether local or remote, can be managed through the menu entries at the end of the **Populate** menu. Functions include the upload and download of files to/from repositories.

Although Heurist will store and serve audio, video and 3D models, we intentionally limit maximum web upload size to 30M (modifiable through server settings, can be bypassed with direct server access) to discourage anything beyond small clips. Ther are two reasons. 1. to avoid saturation of limited storage shared by thousands of databases; and 2. to discourage large uncompressed images and map scans, video and audio files which are better delivered through a dedicated map server or streaming service (although Heurist has a built-in tile server and IIIF capabilities, the default file delivery is monolithic which works poorly for large files and non web-compatible formats such as TIF - stick to JPG, PNG or GIF).

For a detailed discussion see Chapter 6, including its sections on file uploads and IIIF.

### Insert field: reusing an existing field 

Rather than defining every field from scratch, you can pick some frequently used pre-defined fields from the existing **Base fields** (the list is extended by any fields you create from scratch, see later). A *field* in a record type is a particular use of the *base field definition* from which it is derived, not an entirely independent field. Each use can have its own label and instructions. For example *Name or title* might appear as *Title of painting* in one form and *Book title* in another or *Family name* in another.

A base field is a reusable definition with a consistent meaning (field type, vocabulary and target record type as appropriate). It also defines default values for name, description, semantic URI and so forth, which are automatically transferred to any field created from the base field (and can then be edited).

You can rename the fields created from the base field to what you actually want once selected - the new name applies to the current record type only (the base field retains its name). However it is important that the base fields chosen should have a similar sense of meaning, e.g. use Start date for Birth date but not for the end date of an event, Creator for Author but not for participants or characters in a play, Short description for Abstract but not for a transcription of the full text, Extended description for Notes but not for the title of a work.

Use the existing base definitions as much as possible, without stretching their meanings. Significant change to the meaning of a field may later lead to confusion and reduce the degree of interoperability between databases. Reusing shared definitions carefully supports compatibility, structure imports and exchanges between databases.

To reuse an existing field in a new record you have two options:

1. Start typing the name in the lower section of the form; a dropdown will appear with any partially matching field names from which you can select an appropriate field;
2. If you see nothing suitable, click on *Choose base fields* in the top section of the form:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/L8kimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/L8kimage.png)

This will popup a list of all the existing fields defined (represented by their base fields), organised into tabs (corresponding with the groups defined in Design &gt; Base fields). There are more than two hundred fields already defined, with many more that can be downloaded from registered databases through *Design &gt; Browse templates*.

1. At the top right of the form, use **Search for field** to find an existing definition;
2. Check its meaning and data type, then select the field or fields to insert.
3. If searching for a standard definition, try its English name first, as well as any local wording which might apply;
4. You can select several fields, then search again and select more : all selected fields will be inserted;
5. Fields with a tick rather than a checkbox are already included in the record type being edited (a field can only be included once in a record type).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/j2iimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/j2iimage.png)

To enter several values, for example authors, do not create multiple fields (as one often sees in spreadsheets with columns labelled xxx 1, xxx 2, xxx 3 etc.) but simply make the field *repeatable* (multi-valued).

For two or more distinct roles such as **Artist** and **Restorer**, you may use separate *record pointer* fields, use a single repeatable record pointer field to an intermediate record which includes rôle, date, source and other relevant information and points to the target record type(s), or use a single *relationship marker* field and describe the rôles in the relationship type.

Intermediate records or relationship marker fields are preferred wherever there are many possible values or it is important to provide additional information about the role/relationship eg. sources, notes or dates.

If you need to define the reciprocal relationship eg. isWideOf vs isHusbandOf, isOwnedBy vs isOwnerOf or isStudentOf vs isMasterOf it is best to use relationship marker records. However all relationship records use the same structure, so relationships with structure diverging significantly from the standard structure are best handled through an intermediate record.

<table id="bkmrk-propertylevel-at-whi"><colgroup><col></col><col></col></colgroup><tbody><tr><th>Property

</th><th>Level at which to manage it

</th></tr><tr><td>Fundamental meaning and data type

</td><td>Base field

</td></tr><tr><td>Vocabulary or relationship vocabulary, where applicable

</td><td>Base field

</td></tr><tr><td>Permitted target record types for pointers and relationships

</td><td>Base field

</td></tr><tr><td>Default name and help text for future uses

</td><td>Base field

</td></tr><tr><td>Name and help in a particular form

</td><td>Field in the record type

</td></tr><tr><td>Requirement, repeatability, width, height, order, and default value

</td><td>Field in the record type

</td></tr></tbody></table>

### Insert field : creating a new field

Use the lower part of the form if no existing definition fits. Start entering a name. After three characters, Heurist suggests possible matches with existing fields. Check these before creating another definition.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/gK0image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/gK0image.png)

If none is suitable, select the new name you have typed (which will be flagged NEW).

- Enter the default description (which is used as the help text shown under the field when help is turned on) and choose the data type;
- For a terms list or relationship marker field, select or create the appropriate vocabulary;
- For a record pointer or relationship marker, configure allowable target types;
- Set the requirement and repeatability as appropriate.
- Where you are mapping to a formal standard or linked-data ontology, add the relevant semantic/reference URI rather than relying on the label alone.  
    Note: in an upcoming version of Heurist it will be possible to pre-populate th semantic URIs form a reference database maintained by *Heurist Network*.

**Create new field** adds the field to the form and creates a reusable base field with the field type, name, description, and if applicable vocabulary and target record types selected.

**Create and customise new field** does the same, then opens the local settings for the current record type. This allows you to configure some more specific settings for this record type, such as showing a terms field with buttons rather than a dropdown, supplying a default value, enabling parent-child record pointers or automatic filtering of the selection list.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/nllimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/nllimage.png)

### Inserting connections

**+ connection** actually duplicates **+ field** but only shows the two special connection fields. It's there to encourage users to make use of these fields to connect their entities / record types together, which is an essential function of Heurist.

### Organising the form - tabs, headings and explanatory text

Tabs and other headings/separators can be used to make your forms much more usable. You will first be asked what sort of separator is required, and after initial creation you will be able to enter the name and description (which will show as the text below the name if Help is on).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/BRWimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/BRWimage.png)[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/t5mimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/t5mimage.png)[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/Xjkimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/Xjkimage.png)

Use **+ tab / heading** to group fields that people fill in together. Typically the first tab will contain the most critical identifying information - identifier, title, short description, basic classification, thumbnail etc., and subsequent tbs will contain more specialised information such as detailed descriptions, location, events, measurements, classification, textual content, bibliographic references, notes etc.

- **Tabs** run across the top of the form.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/li1image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/li1image.png)

- **Tab (new group)** starts another group below the first tab group.
- **Blocks and Section headings** divide a tab or block into smaller groups with specific behaviours (for collapsible sections, choose whether they open or close by default).

Use the heading's help text for instructions which apply to a group of fields. It may be left blank.

To obtain a simple divider line you can simply leave both the name and the description/help text blank.

To move a whole group, drag its tab, block or section heading up or down in the tree rather than repositioning each field individually.

##### Explanatory text

Use **+ explanatory text** to insert more more substantial instructions or examples which appear on the data entry form for this record type. Its heading remains visible when Help is off; its body appears when Help is on. Explanatory text is simply to allow instructions or explanations at a particular point in the form, it does not represent any sort of field in which a contributor enters a value.

**Create sub-record**

This is a complex function. We recommend, therefore, making a backup copy of the database with Admin &gt; Clone before running it (and perhaps trying it on a clone before running it on your production database).

Essentially you identify a series of fields which should be moved into a connected child record and create (or choose) this record type and al lteh data in those fields is moved into those record and connected back to its source by a child record pointer in the source.

## 5.3 Edit existing field definitions

Choose **Edit definition** in the dropdown next to the field.

The edit field definitions form opens up within the data entry form and gives access to all the settings specific to the current field - field name, help/description, field width and height, default value, incrementing and several controls on access to and display of the field (see later).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/dgtimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/dgtimage.png)

Checking the box “*also change base field name and help*”, provides a convenient way of updating the name and description of the *base field* – this will not change the name and description in any other record type, but will change the defaults for future fields created from the base field.

Some settings (the field type, the vocabulary used, the target record type(s)) are functions of the *base field* on which the current field is based and are thus shared with all record types which use this base field. They may only be edited through the Base field editor).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/wrqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/wrqimage.png)

The **Additional** section of the field structure edit form allows for an extended description of the field simply for documentation purposes (it does not appear anywhere in the interface, but is included in XML and archive output). It also allows the Heurist team to block certain fields from modification through the Status dropdown.

The bottom of the form shows the local ID in the database, and the Concept-ID which represents this field with globally unique identifier which is used to map structure across databases. The Concept ID is only displayed for fields originating in other databases or local fields when the database has been registered.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/1xXimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/1xXimage.png)

#### Editing the base field

TODO

### Set requirement and repeatability (cardinality)

These are independent properties: **requirement** governs whether a value should be present; **repeatability** governs how many values the record may contain for the field.

<table id="bkmrk-requirementuse-it-wh"><colgroup><col style="width: 135px;"></col><col></col></colgroup><tbody><tr><th>Requirement

</th><th>Use it when

</th></tr><tr><td>**Required**

</td><td>A valid record must have a value. Use sparingly: a source may omit information, and many research records are intentionally incomplete during investigation.

</td></tr><tr><td>**Recommended**

</td><td>A value is desirable and the field should be prominent in the form, but it may be absent. This is a useful starting point for most new fields.

</td></tr><tr><td>**Optional**

</td><td>The information is useful for some records but not relevant in many cases. Contributors can hide optional fields in the entry form to have a cleaner interface for entering the important data. Clicking the *Optional* checkbox at the top of the data entry form displays all the optional fields when required..

</td></tr><tr><td>**Hidden**

</td><td>Keep the definition without including it in ordinary entry and display. Useful for unused template fields or internally generated data; not a substitute for access restrictions.

</td></tr></tbody></table>

For example:

- the title or identifying description of a painting may be *required*, the date can be *recommended* because not every work can be dated, and conservation notes *optional*.
- A painting may have several artists, so the Artist pointer should be *repeatable* if that possibility is within the scope of the database. A field can be *required* and *repeatable*: together these settings express that at least one value is expected.

After setting *recommended* or *optional* fields to *required* or setting *repeatable* fields to *single value*, run **Admin → Verify integrity** to identify and correct any records which do not satisfy those restrictions.

### Change data types and constraints

Do not treat a change in data type as merely changing the way a value looks on the form. A field may be used in several record types, and the data may already be stored, indexed or used by searches, saved facets, reports, calculations, title masks, imports or websites.

A change to the base field type can require migration through export of the field, some modification in a spreadsheet or Open Refine, and re-import. Even if the interface permits changing a definition, test what happens to existing values first. The following examples illustrate typical cases:

<table id="bkmrk-existing-field-and-p"><colgroup><col style="width: 273px;"></col><col></col></colgroup><tbody><tr><th>Existing field and problem

</th><th>Recommended approach

</th></tr><tr><td>Text measurements such as `<span class="editor-theme-code">34 cm</span>`

 need sorting and calculation

</td><td>Create an appropriate numeric field with a consistent unit. Review and convert values; retain original transcriptions if meaningful.

</td></tr><tr><td>Free text material names contain many spelling variants

</td><td>Create or reuse a vocabulary and a terms-list field. Map existing labels to the intended terms, resolving ambiguous or uncertain values rather than mechanically replacing them.

</td></tr><tr><td>Author names are repeated in publication records

</td><td>Create/reuse Person records, resolve name variants and identities, and populate a pointer. A text match alone does not establish that two names refer to the same person.

</td></tr><tr><td>A pointer previously allowed Person or Organisation, but should now be limited to Person

</td><td>Check the actual linked record types and every use of the shared base field. If only one local use needs the restriction, consider a new appropriately constrained base field.

</td></tr><tr><td>A terms field is being restricted to a narrower vocabulary

</td><td>Inspect the terms already used, decide how values outside the permitted selection will be handled, and check other fields sharing the base definition.

</td></tr></tbody></table>

A safe migration usually proceeds as follows:

1. Examine existing records and usage counts. Export the relevant data, identifiers and definitions as a reference.
2. Before a potentially destructive or large-scale change, make a suitable backup or test on a clone (see Chapter 10). Take particular care with large databases and their attachments.
3. Add a destination field or record type without deleting the source. Work out how the values will be mapped, including blanks, uncertain values and multiple values.
4. Try the conversion on a small representative set. For bulk changes, use the appropriate import or recoding functions (Chapter 6 and [Chapter 7a: Recoding and verification](https://docs.heuristref.net/books/understanding-heurist-2026-vsn-7/page/ch-07a-recoding-and-verification)). When using CSV to update records, preserve reliable record identifiers and verify that the import will update the intended records rather than create duplicates.
5. Compare data and linked-record counts, check exceptions and update dependencies such as queries and title masks. Ask someone else to try the revised form where appropriate.
6. Hide the obsolete field initially, if useful, or remove it only once the migration has been checked and the original data is safely retained wherever it is needed.

Not every structural change warrants cloning a whole database. Reordering fields or adjusting a help text is low-risk. Converting populated fields, merging terms, transferring data or altering the meaning of a connection calls for much greater care.

**Insert a default value for new records**

The default value is applied to the field for all new records. Where it is a controlled value, it is chosen from a dropdown (terms) or browse for records (record pointer), or it is simply typed in for text, date and numeric fields (`<span class="editor-theme-code">today</span>`, `<span class="editor-theme-code">yesterday</span>` and `<span class="editor-theme-code">tomorrow</span>` are acceptable values for dates which will be converted to actual dates).

Default values can save a lot of time where most records will have the same value, eg. setting count to 1 where most records relate to a single object or condition to 'exists' where most of the recording relates to actual objects. If a preselected default value could be mistaken for an observation it is generally not a good idea to use a default.

**Incrementing values**

For simple text and numeric fields one can alternatively define an **increment**. This will provide a default value for new records which increments the largest number found at the end of any of the values for the field.

- If the field contains values such ACR-1, ACR-2, ACR-5, ACR-6, ACR-95, it will automatically generate ACR-96.
- If the numbers are ACR-0001 …. ACR-0095 it will generate ACR-0096.
- If the last value was XYZ-0095 it would generate XYZ-0096

Increment takes its cue from the highest number that it finds at the end of any value). The default value generated is editable.

For text and numeric fields, an **increment** suggests the next number. Heurist looks for the largest number at the end of an existing value. With ACR-0001, ACR-0005 and ACR-0095, it suggests ACR-0096. If the highest suffix belongs to XYZ-0097, it suggests XYZ-0098. Take care when several numbering systems share a field.

You can edit the suggestion. An increment does not guarantee uniqueness. Use **Admin → Find duplicate records** to find possible duplicates, compare them and merge records where appropriate. Heurist retains connections and redirects merged record identifiers. Refer to Chapter 10 for duplicate detection and merging.

### Hide a field or restrict access to its values

Fields can be marked as **Hidden**. In that case neither the field nor its value (if any) is shown in any mode *except* structure modification. Hidden fields are particularly useful, and were originally developed, to allow a template to contain many fields for different uses so that they are available to be unhidden as required, rather than presenting the user with a plethora of fields which is highly confusing/off-putting, that they then need to delete (and in the process lose, requiring more thought than simply exposing an existing field).

For example, the supplied Person record type contains a lot of fields which will only be useful to biographical or prosopographic research, whereas many projects only require a name and perhaps gender, birth and death years. But if the database later evolves into more detailed analysis, leaving the extra fields as hidden rather than deleting them means they can be reinstated with a single click. Retaining hidden fields has no noticeable effect on performance.

**Individual field/value visibility**

By default all values are visible to anyone - owner, logged in user or member of the public - who has access to view the record.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/Lxiimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/Lxiimage.png)

**Restrict visibility** restricts visibility of the data for the field from members of the public (not logged in) or even further to only the owners of the record. For example, you might publish a site description showing the data from most fields, while restricting access to the fields which reveal its precise location.

- **Visible to anyone who can view the record** follows the record’s access settings.   
    To withhold a particular value from the public, hover over the field and click the eye symbol. The value turns grey to show that it is not visible to the public even if the record itself is public. You can still edit the value.
- **Visible to anyone + hide from public checkbox** keeps the eye visible and adds a checkbox below the field. Either control hides the value from public view. Use this option when contributors need a reminder to consider disclosure.
- **Visible to logged in users only** hides the value from anonymous visitors.
- **Visible to owner/owner group only** limits it to the record’s owner or owning group.

Note: Record ownership, visibility of the record and access to an individual field are separate matters. To be sure you have the settings right, test a confidential field from the perspective of a normal contributor or anonymous visitor, including the relevant reports and published pages; do not infer permissions from the administrator's edit form sicne you will see things others will not.

See Chapter 10 for access policy and Chapter 9 for publishing.

### Control changes to a value

**May modify** determines what classes of user are able to edit the data in teh fields

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/rY2image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/rY2image.png),

By default this value is set to **Editable** allowing ordinary data entry. Choose **Edit discouraged** to warn users before they change a value that occasionally needs correction. Lock a field when the original value must be preserved, for example an identifier imported from a legacy database or a calculated field which should not be tinkered with..

### Removing a field

To remove **a field from the whole record type**, hover over its name in the navigation tree and click **Delete**.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/HBeimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/HBeimage.png)

Heurist will check that you want to do this:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/ppdimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/ppdimage.png)

By default the field is removed from the record type, but the data is retained. It then appears at the bottom of the form labelled "*Non-standard data for this record type*". To restore the field for all records of this type, click the upward arrow beside a retained value. Heurist restores the base name and description. Reapply any local wording, such as *Title of painting* in place of *Name or title*.

If you are sure that the data in the field is no longer required, check the box in the popup. Once this is done the data is permanently deleted when you click Proceed.

If no values use the base field anywhere in the database and it is not referenced by any record type, Heurist will offer to delete the definition too. It is a good idea to keep standard base fields which were part of the initial set up of the database, as they may come in handy later and they promote standards across many databases. Remove a custom definition only when you are sure it is redundant.

To remove a value from a record you are editing, hover over the field and click the **X** beside that value. This is not part of structure modification, it is a normal data entry function.

## 5.4 Calculated field values

Heurist provides an ability to compute field values in a variety of ways, enabling users to integrate statistical analysis into the process of data entry, or the generation of websites. A particularly useful way of using this is to automatically split up a complex field, such as a bibliographic reference or a complex item identifier, into its components.

The calculation can be based solely on fields within the record (e.g. combining the length and breadth of a painting to calculate its area) or can combine information from linked records (e.g. counting all the children of a particular Person).

Rather than using special calculated fields, Heurist simply stores the result in an ordinary field. Choose a field type that can hold the result, for example a text field (anything), numeric field (numbers only), date field (appropriately formatted dates), term list field (results which are term codes), record pointer field (record IDs).

Calculations are stored field values, not a separate type of field, and are not the same as the constructed title (section 5.7) although calculated field values can be used in the constdructed title when the simple title mask system is unable to satisfy your formatting needs.

A calculated field can be searched and used elsewhere as a field value. You might use it to normalise a legacy reference, calculate an area, or summarise the number of records of a given kind linked to a person. Keep source values and derived values separate so the calculation can be revised later.

**Defining a calculation**

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/bCAimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/bCAimage.png)

- Open the field definition and click **select** beside **Formula**.
- Choose a saved calculation or click **Add new calculation** button which will lead to the calculation construction form, where one can develop the code using [SMARTY syntax](https://docs.heuristref.net/https:/www.smarty.net/docs/en/language.basic.syntax.tpl/) in the same way it is used for custom reports (see [Chapter 8a: Getting started with custom reports](https://docs.heuristref.net/books/understanding-heurist-2026-vsn-7/page/8a-getting-started-with-custom-reports)).
- You can simply ask an AI to write Smarty code for you and replace the variable names it uses such as {$pages} with the appropriate Heurist field such as {$r.f1118}.
- The final line of the code must print a value which is the bare value which will be inserted into the field. See example below.
- Save the calculation and test the field on records with known source values. Make sure the calculation copes correctly with missing values, division by zero and otherpotential error conditions.
- Check the stored result in the entry form and in a search or report.

**&lt;add illustration&gt;**<span style="color: rgb(146, 69, 0);"> Screenshot detail — Show Formula and the selection control beside it, then the editor with a short calculation and its destination field.</span>

<p class="callout warning">For numeric, date and single-line text results, avoid HTML; a multi-line text used for formatted content can contain HTML as in a report.</p>

**Examples**

In these examples, `<span class="editor-theme-code">$r</span>` is the current record and `<span class="editor-theme-code">f1014</span>` means field 1014. Substitute the field and record type IDs from your database. Test each example with known values before relying on the result.

To calculate an area, multiply two dimensions expressed in the same unit.

```smarty
{$r.f1014 * $r.f1013}
```

To display a full name, keep given and family names in separate fields and join them with a space.

```smarty
{$r.f18} {$r.f1}
```

Suppose field 1118 contains `<span class="editor-theme-code">Nakada1982_01: 152-3, II-197</span>`. To extract the short title, remove the colon and everything that follows it.

```smarty
{$r.f1118|regex_replace:'/\s*:.*$/':''}
```

To extract the page reference, remove everything up to and including the first colon and any following spaces.

```smarty
{$r.f1118|regex_replace:'/^[^:]*:\s*/':''}
```

**Summarise linked records**

The query uses `<span class="editor-theme-code">[ID]</span>` for the current record. The final argument supplies that record. For example, count linked life events if Life event is record type 48.

```smarty
{$heurist->getRecordsAggr(array('id','count'), '{"t":"48","linkedto":"[ID]"}', $r) }
```

To calculate mean height, suppose Person is type 10 and Height is field 1014.

```smarty
{$heurist->getRecordsAggr(array(1014,'avg'), '{"t":"10","linkedto":"[ID]"}', $r) }
```

The first argument pairs a field identifier with an operation such as `<span class="editor-theme-code">sum</span>`, `<span class="editor-theme-code">count</span>` or `<span class="editor-theme-code">avg</span>`. A call can include several pairs.

It is possible to execute several aggregation requests per call. The first parameter of *getRecordsAggr* is an array of pairs using either sum, count or average: field id: sum | count | avg

It is also possible to perform a defined query and work with the result set as usual in smarty. This example lists titles for all records of type 48. It illustrates using a loop. For a single numeric field, adapt the calculation to return one number.

```smarty
{$records = $heurist->getRecords('{"t":"48"}')}
{foreach $records as $item}
  {$rec = $heurist->getRecord($item)}
  {$rec.recTitle}
{/foreach}
```

To limit a query to linked records of type 12, supply the current record as the second argument.

```smarty
{$records = $heurist->getRecords('{"t":"12","linkedto":"[ID]"}', $r)}
```

### Recalculate and check the results

<span style="color: rgb(0, 0, 0);">After changing a formula, use Admin → Rebuild calculation fields to refresh existing values. Check a known result before and after the rebuild. For a count of linked events, try a person with two events and another with none.</span>

Test formulas before adopting them for an entire record type. A numeric zero is different from an unknown value; an empty input or a value in inconsistent units must not silently become a confident answer. Try a complete record, an incomplete record, zero where legitimate, multiple values where allowed, and a record with no linked results. If the output is to be numeric or temporal, ensure the formula returns an appropriate single value. Adjust the formula for the actual repeatability and datatype of the fields it reads.

Consider dependencies. A calculation that uses only fields in the current record is usually simpler to maintain than one which queries many linked records. For example, adding a new Life event might change an existing person's aggregate even though the Person record itself has not been edited. Do not assume that a change elsewhere immediately refreshes every stored calculation. Check the result after editing the current record and after editing a linked record independently.

Use **Admin → Rebuild calculation fields** when introducing or revising calculations for existing records, or when their stored results need refreshing. Review the options for the scope of the rebuild, test on a small sample when possible, and verify representative outputs afterwards. On very large databases or for formulas querying many records, consider the cost of recalculation. Avoid circular dependencies between calculated fields or between a calculation and a title which depends upon its output.

Document the purpose of the calculation, the relevant input fields, the expected units, and how it treats unknown or missing values. If the result is automatically maintained, consider discouraging or locking manual modification of the destination field. Avoid treating the default value of a field as a substitute for an actual calculation.

## 5.5 Manage vocabularies and terms

One of the most important features of Heurist is its ability to provide categorisation / classification with structured terminology through **Term list** fields.

Term list fields use a **Vocabulary** to control the terms which may be selected through a dropdown in data entry or imported into the database. Controlled lists of terms help prevent errors in data entry which arise from the use of free text fields, and are more conducive to accurate searches and quantification of results.

Vocabularies can be hierarchical, for example, a Language vocabulary might have the following structure:

- Language (this is the name of the field or term list)
    - European
        - English (term)
        - French (term)
    - Asian
        - Vietnamese
        - Mandarin
    - African
        - Arabic
        - Swahili
    - etc.

Searching a field based on a higher level term, eg. Asian in theis example, will automatically include any records which contain a lower level term such as Mandarin or Vietnamese.

Heurist provides an extensive set of predefined vocabularies which you can edit and add to as required.

Term lists are also used for specifying relationships for *Relationship Marker* fields. In this case, terms may be defined as the inverse of one-another, for example Is Parent Of is the inverse of Is Child Of.

The following properties help other contributors interpret terms consistently.

<table id="bkmrk-propertywhat-to-ente"><colgroup><col style="width: 142px;"></col><col style="width: 560px;"></col></colgroup><tbody><tr><th>Property

</th><th>What to enter

</th></tr><tr><td>**Term**

</td><td>The label displayed in the tree of terms for data entry, selection and elsewhere

</td></tr><tr><td>**Description**

</td><td>The meaning of the term including hwo it is defined. The more information provided the better the longevity of the meaning of the term.

</td></tr><tr><td>**Standard Code**

</td><td>A widely used identifier, such as a three-letter country code or Munsell colour code.

</td></tr><tr><td>**URL / semantic URI**

</td><td>A reference to an authoritative definition or a formal identifier for the concept.

</td></tr><tr><td>**Image**

</td><td>An illustration to display during data entry, ideally 400 × 400 pixels.

</td></tr><tr><td>**Status**

</td><td>Set to *Approved* or *Reserved* when the term should be protected from further changes. The latter can only be overridden by the Heurist team to maintain coherence across all Heurist databases.

</td></tr></tbody></table>

Where the same concept is required in more than one vocabulary, consider linking to the existing term instead of creating independent copies. For example, create a regional selection from the existing country vocabulary rather than re-entering the definitions of those countries. This keeps the identity and descriptions consistent and makes corrections easier to manage.

Use a hierarchy where broader/narrower categories are useful, and use the field's term selection to decide which entries contributors should actually choose. Where available, the checkbox or radio-button presentation of a terms-list field may be helpful for short lists; choose this according to the purpose and multiplicity of the field rather than its visual appearance alone. Image terms can help users distinguish objects, motifs or classifications with which they are not familiar. For multilingual term labels, see the language configuration discussed in Chapter 10; check which interfaces display translations in the version you are using.

##### Choosing the vocabulary

When defining a terms list field, you need to either select an existing vicabulary or add a new one with the **+ add vocabulary** button. The pencil icon opens the vocabulary editor if you need to adjust the vocabulary, but we recommend doing this later when first entering data for the field.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/4Jximage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/4Jximage.png)

### Managing terms in a vocabulary

You manage the vocabularies that underly term list fields via the Manage Terms screen. Here you can edit the standard vocabularies, or create new vocabularies and terms. Click a vocabulary to show its available terms. Open **Design → Vocabularies** and select a vocabulary to show its terms.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/8qZimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/8qZimage.png)

#### Terms panel

The terms panel shows a list of terms in a vocabulary, hierarchised if appropriate, as shown above

Dragging a term will either move it under the term onto which it is dragged (the default) or merge it with that term (if *merge into target term* is selected). Check the destination before dropping it: moving a branch moves its descendants. Existing records linked to a term retain that reference, but queries which rely on the hierarchy can now have different results.

When terms are merged, records using the source term are reassigned to the target term. The distinction between the two terms is lost, and the merge is not reversible through the vocabulary editor. For example, merging separate spelling variants may be appropriate; merging *carved* and *engraved* merely because contributors sometimes confused them will lose the distinction. Before merging is completed you will be able to verify and choose which labellign to retain:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/RALimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/RALimage.png)

Check usage and which term will survive before accepting the confirmation. To keep both concepts, cancel the merge and move one under the other without merging them.

When you correct an existing label it makes no change to the data stored in the database (the code for the term). The values simply show the corrected label rather than the former label. Changing a label does not create a new value.

*top -&gt;* provides a place to drag to the top level of the vocabulary.

The terms show the total count of usage in \[ \] that is the number of times the term is referenced in a terms kist field in all records in the database. This is very useful to spot unused terms which may no logner be relevant. Terms which are in use cannot be deleted.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/4WKimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/4WKimage.png)

Point at a term to see additional controls as shown above. The four controls are:

- pen = **edit** : opens the editing form shown below with the existing data for the term;
- X = **delete** : deletes the term, but only if no records use the term
- **+ = add child** : adds a new term hierarchically below the current term
- triangles = **change order** : this will display a draggable list of terms within the current branch (that is terms at the same level as the term under the cursor) - in the example below, Armenia is being dragged to a new position. The terms can also be sorted by ID (the order in which they were defined) or alphabetically (the default unless otherwise specified).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/QPyimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/QPyimage.png)

**Term controls**

The title bar of the **Terms** pane, below, provides the following functions.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/Qnbimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/Qnbimage.png)

**Find**

Enter part of a label in **Find** at top right of the terms panel before. This searches across all vocabularies. Click a match to locate it in the tree of vocabularies and terms.

**Add a term**

If a term is selected in the tree, the new term will be added as a child of the selected term.

The basic addition form allows terms to be accompanied by a description and a standard code (useful where one exists, such as the 2 and 3 letter codes for countries or Munsell colour codes). It also allows a small image (400x400 suggested) to allow visual selection during data entry.

<p class="callout info">We strongly recommend an adequate description and/or semantic URI so that your data will have meaning in the future.</p>

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/C3yimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/C3yimage.png)

**Add a term by reference**

Existing terms in other vocabularies can be added to a vocabulary as a reference to avoid defining the same term in several places. One can navigate to different vocabularies with the dropdown (righthand image) then select one or more terms to be added by reference (lefthand image).

.[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/98himage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/98himage.png)

Terms by reference are shown preceded by their source vocabulary:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/OZqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/OZqimage.png)

**Import terms, Translate terms, Export terms**

Terms or their translations can be imported in bulk from a CSV file or from pasted CSV data. The following form is displayed:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/S7rimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/S7rimage.png)

1. Prepare data for import as a comma or tab-separated file with column headings;
2. Hierarchical terms can be imported by separating levels with periods, eg. Europe.France.Paris
3. Translations should be preceded by their three letter language code, eg. ENG: or FRE:
4. Paste the data or upload an existing CSV file (e.g. a previously exported vocabulary);
5. Click **Analyse**, and preview the data to be imported in the lower panel;
6. Map columns to term fields on the right. When ready to import, click **Import**.

**Export terms** will simply export all terms in the vocabulary as a CSV file. If a term is selected, the export will export the term and all terms hierarchically beneath it. Hierarchical terms are shown with period separators, eg. *Language.European.French*

**Delete selected**

One can delete multiple selected terms. It is also possible to delete an entire vocabulary which will delete all terms within the vocabulary.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/zJMimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/zJMimage.png)

However neither of these deletions will proceed if the vocabulary is used by en existing field or if any of the terms have been used in existing records.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/1iwimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/1iwimage.png)

**Group unused terms**

This will move all unused terms to a group at the end of the vocabulary. This is a useful step preceding deletion of unused terms, as one can simply select the group rather than selecting each individual term within a long vocabulary.

##### Creating a vocabulary

To create a vocabulary, click **Add Vocabulary** which will bring up the following form.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/gO5image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/gO5image.png)

Note that in this case the checkbox for *Use in relations* is checked. This means that hte vocabulary created can be used in *relationship marker* fields and can contain forward and reverse relationships. Normal vocabularies do not have a directionality, cannot identify inverse terms, and will not appear as a vocabulary for relationship type in a relationship marker field.

Adding a new term to a relationship vocabulary also allows you to define it as symmetrical (for example, *related* works in both directions)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/6Zyimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/6Zyimage.png)

or to select the inverse term:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/htdimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/htdimage.png)

## 5.6 Connect records

A powerful feature of Heurist is the ability to relate or link records together to connect your data in a meaningful way without the complexity one might be familiar with in relational systems. Relationships are immediately available between ANY record types, without any further work, but these should ALWAYS be constrained so that only particular relationship types are allowed between particular pairs of record types.

We have two powerful methods for embedding connections directly in the records so that they appear contextualised in the data entry form: *Record pointer* &amp; *Relationship marker* fields.

Record pointers are the workhorse for quickly and easily building simple relationships between records. Use a record pointer field to establish a hierarchical relationship through a pointer to a parent record (e.g. a chapter belonging to a book or a photograph belonging to a collection) or to indicate records with a specific role in relation to the entity being described (e.g. the author of a book, the producer of a film, the venue where a play is performed, a birth or commemoration event, a qualification).

Relationship markers are similar to pointers but carry additional information; minimally, a relationship type, but also commonly a date range over which the relationship is applicable. Relationships are useful where there are lots of potential types of relationship (e.g. roles that people may play in relation to a theatre production), as an alternative to defining a separate pointer field for each role.

They are also useful where the relationship has a limited duration (e.g. relationships of employment, patronage, residence or exhibition/loan).

**Which to use**

As a general rule, use a pointer field, constrained to a specific record type (e.g. place, person, series, component), where you will record a single value (e.g. parent) or a small number of values (e.g. authors) which have an unequivocal relationship with the entity being described and where multiple pointers are all equivalent (although they may be ordered—authors being a good example).

Use a relationship marker field where you do not know a priori which relationships will be present and/or there are numerous possible relationship types, or the relationships have a temporal range, or the relationships are subject to interpretation and you need to provide supporting information through notes or references.

### When to use a pointer and when a relationship?

**Pointer or Relationship?** The primary difference (as shown in the diagram opposite) between a record pointer and a relationship marker is that in the first instance the relationship details are stored in the record whereas in the second instance the relationship details are stored in the intermediate relationship record, which gives you more control over the relationship (e.g. specifying the type of relationship, date range, label, annotations etc.). The simple rule is, if you simply need to identify a fixed type of relationship, such as an incontrovertible whole-part or a specific function such as Excavator, use a Pointer field. If you want greater richness, such as specifying an open-ended list of roles, e.g. for a film Director, Producer, Gaffer, Actor, Cinematographer, etc. and to enrich those roles with temporal limits, annotation and so forth, then use a Relationship Marker field.

**When to use record pointers**

<span style="color: rgb(0, 0, 0);">Example: Use a pointer when the field name tells you what the link means. A film’s Director field, for example, identifies its director. If you want one field for everyone who worked on the film, use a relationship marker so you can record each person’s role, the dates and the evidence for that particular contribution.</span>

However, if there is a long list and/or time limits eg. in family relationships, or where you wish to add notes and referencing information to explain each relationship individually:

- Either: use a relationship marker field (which allows a list of relationship types in the relationship type field, plus space for additional fields such as time, notes and referencing information);
- Or: use a record pointer field to a new record type (intermediate record) which expresses the relationship and any other information you wish to record. In this case you are effectively introducing a typ of relationmship record, but one which does not use the special functions (notably inverse relationship types) of relationship records.
- Where some entity (e.g. an author), is referenced by many records. The data about that entity (name, title, date of birth, location, roles etc.) can be entered once into the record describing the entity and then referenced from as many other records as you wish. This is preferable to listing all the related records in the single record to which they are related (which is why we reference an Author for each book or artiucle they wrote, rather than listing al lthe books and articles under each author).
- For resource pointer fields, where you wish to constrain the pointers to one or more specific record types. This is useful, for example, if you want a pointer to a person or organisation (e.g. as the owner of copyright) and want to make sure that this pointer can only point to one of these entities and not to, say, a website or an artefact. **When to use relationship markers**
- If the relationship is not permanent (i.e. it has a time range, such as a person as emperor of an empire)
- There are several different types of relationship possible between any pair of entity types (for example, an organisation can be related to people as director(s), owners(s), member(s), student(s) etc. Rather than creating separate pointer fields for each of these relationships, they can be created as relationship records with a range of relationship types)
- The relationship is not unequivocal or has rich information associated with it, and therefore requires commentary, justification or bibliographic references (which can be entered as Interpretations or notes in the relationship record – there is nowhere to store additional information in a pointer field);
- The set of relationships is open-ended or requires complex constraints, such as genealogical relationships which might be extended with new relationships, and where one might wish to specify, for example, that a person can have no more than four grandparents, only two of whom can be grandfathers.
- By using relationships, you can record additional information about the relationship, including the type of relationship (from a list of allowable types), the date range of the relationship and notes about the relationship

**Cardinality**

These connection fields also allows constraint of the number of connections / relationships allowed (e.g. one can only have one birth event and two parents or many specimen bags can only belong to one context).

Below, we explain the theory behind pointers and relationships. Which should you use, when and why? Choose the connection by asking what you need to say about it. Start with one example, then try a second that is harder to describe.

<table id="bkmrk-what-you-need-to-exp"><colgroup><col style="width: 221px;"></col><col style="width: 145px;"></col><col></col></colgroup><tbody><tr><th>What you need to express

</th><th>Use

</th><th>Example

</th></tr><tr><td>The field name explains the link

</td><td>Record pointer

</td><td>A chapter belongs to a book.

</td></tr><tr><td>Records describe components of a single parent

</td><td>Record pointer to child records

</td><td>A scene forms part of a painting, alternative records describe different attributes for different parent record types eg. a building, a bridge

</td></tr><tr><td>The connection has several attributes of its own

</td><td>Intermediate record

</td><td>A production links a play to a theatre, with a cast and a run of performances.

</td></tr><tr><td>The link needs a relationship term, dates and other info

</td><td>Relationship marker

</td><td>.A person served as mayor of a town between specific dates, recorded in various documents.

</td></tr></tbody></table>

### Record pointers

The simplest way to connect two records to one another is using a *Record pointer* field. For example, if you wish to record that a particular Building is situated in a particular Place, it would usually be sufficient to have a record pointer field called *Location* in the Building record which simply points to the *Place* where it is located. However, Heurist provides many additional ways of linking records to one another, when the simple Record Pointer solution is inconvenient.

A record pointer is a field within a record that defines or references a one-way link to one or more specific record types. You define pointers between data when you create the database structure. The type of a pointer can be constrained so you can only select a record of a particular type (or types).

Similar to term lists, pointers allow a field to be populated from a controlled list, but in this case the list is all records, or a filtered subset of records, in the database of a particular type, or types. This effectively ‘embeds’ all the information from the chosen record in your current record (but it is only stored once, however often it is referenced).

Typically, record pointers are used when there is a specific known relationship. For example, to identify people (authors, owners, actors, ..), multimedia items (pdf, images, video), events, places, organisations etc. with specific relationships to a record. Record pointers can define relationships between heterogeneous records (e.g. events with people records, building with period recods etc.).

For example, imagine a record about a chapter in an edited book. It has one or more authors and it belongs to a book. But it may share the author(s) with many other books, book chapters, articles and so forth, and the book with a dozen or so other chapters, each with different authors. Rather than entering the author(s) as text fields and repeating this information for every chapter in the book, you can create records for each of these Author entities and link them into the record for the chapter. You can then use the Author(s) field (which in this cases is a repeatable field) to select exciting authors in the database, or if they do not already exist, create them. In the same way you can create book records, series records, publisher records and so forth, and simply point to these records instead of re-entering the data.

Using pointers saves typing, reduces data entry errors, and ensures a continuous connection between records that share the same source material (e.g. authors, books, publishers etc.). A record pointer stores the identity of another record, not a copy of that record's title or attributes. For a chapter in an edited volume, one might add a **Book** pointer to the Chapter record type and restrict the target to Book records. Each chapter of a book can then point to the same book record. If one corrects the publication details in the Book record, and the links continue to refer to it and so each of the chapters is contextualised by the oen record, avoiding redundant data.

**Which direction for a record pointer**

A pointer is by nature directional: the link is stored in the source field, and has a target. You can nevertheless retrieve and follow the connection in both directions when creating filters or reports. Choose the direction that makes data entry straightforward. When entering a chapter, you usually know which book it belongs to so enter the link there.

You do not need a mirror field listing every source record in the target. For example, keep a book's authors in the Book record rather than manually recording a list of the books by each person in the Person record. A person may have written hundreds of publications so it is more logical to reference them in each of the works than a list of the works in the person record.

Use a repeatable pointer for several links with the same meaning, such as the authors of a chapter. If there are only a few distinct roles, separate **Author** and **Illustrator** pointers may be clearer.

Note that repeated (multiple) values in a field are maintained in the order they are entered, which can be changed by dragging the values up and down in the data entry form.

#### Configure a record pointer

1. In the source record type, open **Modify structure → + connection**, or choose to add a field of the Record pointer type. Reuse an existing appropriate pointer base field (for example **Creator**) or create one with the intended meaning.
2. Set the allowed target record type or types. A **Publisher** pointer might allow Organisation, for instance, while an **Owner** pointer might allow both Person and Organisation. Restrict the choices where the intended meaning makes this possible; a target type is not a fixed record value.
3. Choose an appropriate field label, help, requirement and repeatability. Distinguish the kind of connection (such as Author) from the type of the connected entity (Person).
4. Review the available pointer mode or selection presentation. For a large set of possible targets, make use of the searchable selector; for a restricted group of targets, see whether a suitable browse-list filter can narrow the choices. A selector filter helps users find records; it should not be mistaken for an access restriction or a substitute for valid target definitions.
5. Test in data entry, first by linking an existing record and then, if appropriate, by creating a missing target. Check the resulting links and try a search starting from the target record. Remember that changing the target types of a shared base field affects its other uses.

A pointer is the simplest choice when its field label fully expresses the semantics of the connection. If you have to record a date, an interpretation or a source for each individual link, do not add a single set of unrelated dates or notes to the source record: that would make it hard to tell which note belongs to which connection.

### Relationship markers

Relationship marker fields provide a built-in method for connecting entities with typed relationships and dating. This is very useful for things like relationships between people eg. family or associates, or between people and groups eg. organisations, associations. It is valuable because Heurist can automatically 'reflect' the relationship so that a relationship marker placed in both records will show the relationship from the perspective of the record where it is located. So if A is shown as Master Of B in A's record, B will be shown as Student of A in B's record (see example of Briuno of Cologner and Willigis, Archbishop of Mainz below).

Relationship records can include start and end date of the relationship as well as other attributes such as notes and bibliographic references, and the user can add additional attributes if they wish, as with any other record type

A **Relationship marker** is a field that defines a two-way link between two records that you wish to connect. Relationship markers allow connections to be established between any two types of entity, but also allow the type of connection to be recorded via a separate relationship record. What the relationship marker does is build in the relationship to the databases structure and prompts the user as they build their database. It provides structure as to what relationships the user can build.

Use a relationship marker when the person entering the data needs to choose what the connection means. For family history, one field can offer several kinship terms. For archaeological contexts, a different field can offer stratigraphic terms. Restrict the vocabulary and target record types to suit each field.

The relationship marker is implemented as a separate record that links two records together, regardless of type. All relationship details are stored in the relationship record itself, which has fields that point to the source record and the target record of the relationship. The relationship marker field is embedded directly in the data entry form – it does not actually contain any data itself, instead it acts as a marker (or prompt) to the user to create a new relationship record (‘show this type of relationship at this point in the form’). When the form is displayed it will find any relationships for the record which satisfy its constraints and display them.

Relationship markers may be further constrained to specific record types and a limited set of relationship types appropriate to that point in the form; the constraints restrict the term list (of relationships available) and the target record types. Relationship markers are useful in recording connections that are less standardised. For instance, have lots of different options (such as stratigraphic relationships or family relationships by birth) or have a time-limited component (such as museum loans or personal relationships by marriage or association) or otherwise require additional information (such as assignments of connections which require interpretation and explanation).

A good example of a relationship is that between a brother and sister. You can use a relatinship to represent Jack being Jill's brother, as in the diagram. In this case, there are three entities at play: Person(Jack) + Relationship(Siblinghood) + Person(Jill). In this case, Heurist automatically deals with Jack and Jill's genders, and implies that Jill is Jack's sister as soon as you enter that Jack is Jill's brother.

<p class="callout info">The relationship marker field in the entry form is a prompt and a place to display the matching relationships; it does not itself store this information. It is not therefore possible to import a relationship makrer, one can only import the relationship records which link tow records.</p>

A Relationship record connects the same two records regardless of the direction from which it is viewed. If corresponding markers are present in both records, Heurist can present the relationship from each perspective, using the inverse relationship term where one has been defined.

For example:

- Person A → **is teacher of** → Person B
- Person B → **is pupil of** → Person A

The inverse should describe the same relationship viewed from the perspective of the second record. For a symmetric relationship, such as **is sibling of**, the term can be the same in both directions.

#### Configure a relationship marker

1. In **Design → Vocabularies**, choose or define a vocabulary for relationships (marked **Use for relations**), with suitable verb phrases and inverses. See section 5.5.
2. In the source form, choose **+ connection** and select the relationship marker type. Reuse a suitable marker base field or create one.
3. Select the permitted relationship vocabulary and target record types. For a family relationship marker, restrict targets to Person and offer only the relevant relationship terms. For archaeological stratigraphy, design a different marker with context-to-context terms and inverses such as *lies above* and *lies below*.
4. In a test record, create a connection using the marker. Identify its source and target, choose the meaning of the relationship, and record any applicable dates, notes or references in the Relationship record.
5. Open the other end, inspect the displayed link, and test the marker with several representative relationships. Decide whether a corresponding marker is useful in that record type too.

It is possible to express relationships without placing a dedicated marker in each form. Markers are particularly valuable because they make expected classes of relationship visible at the relevant point of data entry and restrict inappropriate choices.

All Heurist Relationship records share one record type. Fields added to that type for a particular project purpose become available to other relationships in the database. Keep additions generally relevant (such as dates, interpretation or references).

<p class="callout info">If a particular relationship, eg. a stratigraphic relationship, requires detailed field observations that do not make sense for other kinds of relationship, a specific intermediate record may be preferable.</p>

### Intermediate records

although relationship markers can define the set of relationships which are allowed and the types of entity which are to be related - so we can have family connections of people and stratigraphic relations of archaeological contexts in the same database - relationship records are limited by the fact that there is only one type of Relationship record. So, if one adds additional attributes they will be added to all Relationships.

This may not make a lot of sense if one starts to add, for instance, fields for stratigraphic drawings, photos and field notes describing the stratigraphic relationships, which will then appear for family relationships; although its is perfectly OK just to ignore them, it's inelegant. This is where intermediate records connecting entities come in to play. They take on much the same role as relationship records, but each type of relationship will have its own record type with the attributes specific to that relationship.

However it may be worth creating an intermediate record even if there is only one type of relationship in order not to overload relationship records with additional fields and with a view to adding other intermediate record types in future.

**Sub records and child records / Intermediate records**

Relationship markers are ideal when you wish to record many different types of relatively simple relationships between different records. For example, Relationship Markers are ideally for recording family relationships – there are many different types of family relationship, but from a data perspective most family relationships are quite simple (some simply *is* someone else's mother). However, if you want to record a more complex interconnection between two records, then you may need an intermediate record type. For example, imagine that you wish to record where a particular play was performed. You have a number of plays in your database, and a number of theatres. Now a play is not simply performed in a theatre – each production potentially has a different cast and crew, runs for a different number of weeks, uses a particular text or version of the play and so on. So instead of creating a Record Pointer or Relationship Marker that directly connects a play to all the theatres where it was performed, you may wish to create an intermediate record type, such as 'Production', which sits in between plays and theatres. The 'Production' would record which play was produced and in which theatre(s). You could also record any other information you liked about each Production, such as the cast and crew, acting style, budget and so on. Sometimes you may need to create a number of intermediate record types to link two records together. Thinking about linking records in this way can be a good way of building the structure of your database.Suppose you want to know which theatres staged a play. A direct link tells you where it was performed. Now imagine the same theatre staged it twice, with different casts. Which actors appeared in which production?

Create a **Production** record type with pointers to **Play** and **Theatre**. Each production will have its own record. Add the opening and closing dates, the version of the text, and links to the cast and crew. The *Production*  records will then be linked to the

The same approach works for the painting at the start of this chapter. If you need a role, a source and a degree of certainty for each attribution, create an **Attribution** record pointing to the painting and the artist. Each attribution can carry its own evidence.

These patterns are worth distinguishing explicitly:

```text
Simple pointer:
Painting -- Artist --> Person

Typed relationship:
Painting <-- source -- Relationship -- target --> Person
                         type, dates, evidence

Specialised intermediate record:
Attribution -- Painting --> Painting
            -- Artist ----> Person
            -- Role, certainty, evidence, date of attribution
```

An intermediate record can be searched, displayed and linked as an entity in its own right; it may itself point to further records, including bibliographic references. It does not automatically acquire the special inverse-term behaviour of a standard Relationship record. Avoid over-complicating a straightforward connection: use the simplest structure that captures the distinctions your research actually needs.

### Child records and sub-records

A **child record pointer** is a special mode of record pointer for a component which belongs to exactly one parent record. A *Painting* can have many scenes as child records, and a scene can have further child records for individual figures or motifs. Each *Scene* is a Heurist record in its own right (with its own H-ID, attributes and potential connections), but has a single parent Painting. The child knows the identity of its parent through the parent-child connection, so its title can include the parent's title, and the parent is visible at the top of the child's edit form.

This works both for repeated components and for specialised descriptions of different classes of entity. For instance:

- A building may consist of several *Room* records, several *Doorway* records and one *Roof* record, each with a set of fields appropriate to that component.
- An artefact may have general fields for material, weight and dimensions, and a separate child description for each recorded edge, with location, use-wear and associated evidence entered together.
- A stone artefact may have different child record types describing technical properties specific to a particular class of artefact rather than filling the general form with groups of fields which are only used by a specific class of artefact.
- A Production may belong to exactly one Play and still have ordinary pointers to Theatre, Person and other records. A child record can consequently also serve as an intermediate record.

If a photograph belongs to several collections, or one Person is referenced by many paintings, use ordinary pointers rather than making it a child of all of them. A child is intended to be created and maintained in the context of its parent, not treated as an independent reusable entity in multiple parents.

```text
Painting (parent)
  Scenes  [repeatable child-record pointer]
    Scene A  (description, position, motifs)
    Scene B  (description, position, motifs)
      Figures [repeatable child-record pointer]
        Figure 1 (identity, gesture, clothing)
```

### Child records and sub-records

A somewhat similar usage is to break down sets of attributes which apply to components of an entity or only appy to particular subtypes of an entity. For example:

- Components: individual scenes (components) of a painting or decoration panel might be recorded as sub-records, and they might have further sub-records describing individual figures or motifs.
- An architectural structure might similarly be broken down into components, some of which may be repeated eg. rooms, doorways, while others may only occur once eg. roof, with each of these component types having its own distinct set of attributes.
- Subtypes: A stone artefact might have general attributes such as type of material, weight, dimensions, measurements and artefact class eg. ground axe, core, scraper etc., and then for each of these classes a sub-record, of which only one will be present, describing the more specific attributes relating to that class of object.
- In the Intermediate records section, we used the example of a database about plays and the theatres where they were performed. In that example, we suggested that you might create a 'Production' record type to link plays to theatres. Now each 'Production' would usually, by definition, be a 'Production' of only one particular play – this would be a good use case for a Child Record Pointer. By making the 'Production' a child record of the 'Play' record type, you ensure that each Production is linked to a play and to only one play. This also makes it easier to read your database, as the 'Productions' will be neatly listed in the data entry form for each Play, and the Play for each Production will appear prominently at the top of the data entry form for each Production. In all of these examples, the sub-records are records in their own right, and can be seen as such in the database, but they 'belong to' a specific parent record. This is implemented by making the pointer from the parent record to the component or subtype record a child record pointer (the lefthand image shows only the most relevant fields from the record pointer field modification form, the righthand image shows how the child record indicates its parent):

#### Create a child record pointer

1. Ensure the intended parent and child record types exist. Define the attributes of the child record type, for example Scene number, Description and Motifs. Use Chapter 3 for creating record types.
2. Open the **parent's** Modify structure form and add a pointer field (e.g. **Scenes**). Restrict its target to the intended child type and set the pointer behaviour/mode to child (parent-child) rather than an ordinary record pointer. Review shared base-field usage before modifying an existing pointer definition.
3. Give this field the appropriate requirement and repeatability. A painting can have several Scenes; a building may have just one Roof. These settings describe how many components a parent may have. The child relationship itself expresses the rule that each child belongs to a single parent.
4. In the parent entry form, create a child through that pointer. Save the parent and child as appropriate and inspect the resulting connection. The child should show its parent; do not create an additional user-maintained pointer in the opposite direction simply to reproduce that link.
5. Give the child a constructed title that identifies the parent and the component, for example a painting's title followed by the scene number. Test records in a search as well as from the parent form.

When introducing child relationships to data where ordinary pointers already exist, first verify that every proposed child really belongs to just one parent. Check both ends of all relevant links. Do not simply switch the pointer mode in a populated database and assume that existing relationships, particularly shared targets, will be transformed into valid single-parent children.

#### Removing a child connection

Be particularly careful about deletion of children and parents. Removing a relationship is different in intent from deleting the underlying record and its data. For a normal pointer, removing a value is intended to remove the reference; the target may remain in use elsewhere. With a child, removing its parent connection can leave it without the parent to which it conceptually belongs, or a deletion operation may affect its data. Before removing a child pointer field, deleting a parent record, deleting a child, or moving an existing child to another parent, check what the offered action and confirmation mean for the records involved. Test the actual behaviour in a disposable database or clone, including nested children and children with additional links, rather than assuming all deletion actions behave like ordinary pointers. If the records should be retained, establish the new representation and validate it before removing the old one.

#### Move existing fields into sub-records

The **+ sub-record** command moves selected fields into a new record type, transfers their values and connects the new records to their parents with child record pointers. This can be very useful when a database has developed several distinct groups of attributes that are better described separately. It is a structural and data migration, not merely a way to move fields to a different tab.

For example, a Painting record may originally contain a single group's Scene description, Position and Motifs fields. If a painting can contain a number of scenes, these details should be associated with individual Scene records rather than stored as unrelated repeatable lists. Use the sub-record function to organise existing fields and their data where suitable.

Before running it:

1. Identify exactly which fields belong together and any dependencies in rules, titles, calculations and reports.
2. Examine records with empty, single and multiple values. If lists of values have been entered independently, their intended associations may be ambiguous; don't expect a restructuring command to infer them.
3. Try the transfer on a clone. Verify field definitions, data counts, permissions, resulting child records and links. Review any exceptions individually.
4. Rebuild or adjust title masks, searches, reports and derived fields that referred to the old structure; confirm the newly connected values are accessible before applying the operation to the working database.

Treat this operation as non-reversible through the entry form. A separately stored backup or clone is essential if the original structure and data would otherwise be difficult to reconstruct.

## 5.7 Build useful record titles

One of the most powerful and underutilised features of Heurist is hidden-in-plain-sight. It is the title used to represent records in the results list, in connections, in reports and many other places.

The **Constructed title** is like the reference you might find in the bibliography at the end of a book: it uses a concatenation of important fields, sometimes shortened, to uniquely identify and summarise the database record in question. The constructed title is generated on-the-fly when the record is created or modified.

Constructed titles are used to represent records when they are listed in search results and as the visible representation of the record referenced in a pointer field (first image below) or relationship marker field (second image below).

A **constructed title** (also called Record title or RecTitle) is a generated summary used to recognise a record in a list. A **title mask** specifies which values to include and how to arrange them. The same mask applies to all records of a type and the title is generated when records are created or modified. A well-designed mask is especially helpful in identifying records when browsing possible targets for pointers and relationships. It is a display aid, not a guarantee of uniqueness or a replacement for record identifiers.

Imagine choosing between three paintings called *View of the harbour*. Add the artist and date to the mask so that you can recognise the right painting without opening each record.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/IGqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/IGqimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/ZPCimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/ZPCimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/e8gimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/e8gimage.png)

Check how the titles read in search results and when choosing a record to link to.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/zJPimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/zJPimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/RiVimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/RiVimage.png)

Titles can also appear in reports and visualisations. If you sort by title, put the most useful sorting element first, such as the family name for a person.

### Constructed title creation the title mask

Constructed titles can also be used in reports and visualisations, for sorting, in other constructed titles, and as the constructed title of connected records. We strongly recommend putting a little thought into the design of the constructed titles, as well-designed constructed titles can greatly improve the clarity and ease of use of the database.

The **Title Mask defines the** choice of fields in the constructed title. Title masks are one of the most useful, and perhaps misunderstood or under-used features of Heurist. A separate title mask, with different fields, is defined for each record type. The constructed value is used as the extended title displayed in search results and other lists.

The title mask builds a format with which to build a constructed title from the values of fields in the record.

**Step 1.** Open any record. Click the gearwheel next to **Constructed title** near the top of the form.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/acvimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/acvimage.png)

The editor lists available fields, including fields reached through pointers. You can also open **Edit Mask** after saving a record type.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/EQTimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/EQTimage.png)

**Step 2.** Place the cursor in the blank rectangle in the righthand panel. Select one or more fields in the tree and click **Insert below**. Repeat as needed. Selecting fields from the tree ensures that the names match the definition.

<p class="callout info">Read the detailed instructions at the bottom of the righthand panel. They will tell you most of what you need to know.</p>

- Fields are identified by \[ \] e.g. \*\*\[Title\], pp. \[Start\_Page\]-\[End\_Page\] \*\*might generate: **"Alice in Wonderland, pp. 37-39"** **Conditional text**
- Add optional text before a field (if it has a value) or a different set of text if a value is not available by adding {\\Text for existing value \\Text for missing value} after a field, for example: **\[Starting\_date\] {\\Starting date: \\Start date unknown}** will either generate: **"Starting date: 04-11-1974"** if there is a date, or **"Start date unknown"** if Starting\_date is empty. You can also leave the value blank, in which case nothing will be output in the case of a missing value.
- **Inserting a literal square-bracket** : use two consecutive square-brackets (\[\[ or \]\]).
- **Inserting fields from the tree** : The element names in square brackets should match field names for the record type, and this is ensured by providing a tree of available fields which can be inserted\[image unavailable\]

**Step 3.** Type punctuation and fixed text outside the square brackets. For example, `<span class="editor-theme-code">[Title], pp. [Start_Page]-[End_Page]</span>` could produce *Alice in Wonderland, pp. 37-39*.

**Step 4.** Choose a record in **Test Mask** and click **Test**. Try a complete record and one with missing values.

**Step 5.** When both titles read correctly, click **Save Mask**.

<p class="callout info">You will find it much easier to construct the title mask if you make it easily readable by placing each field on a separate line</p>

### Handle missing values

A label such as *Starting date* makes sense only when you have a date to display. Use conditional text after the field marker.

```
[Starting_date] {\Starting date: \Start date unknown}
```

With a date, the result might be *Starting date: 04-11-1974*. Without one, it reads *Start date unknown*. Leave the alternative wording empty if you want to omit that part of the title. To print a literal square bracket, double it as `<span class="editor-theme-code">[[</span>` or `<span class="editor-theme-code">]]</span>`

A child record can include fields from its parent. For example, give a scene a title that identifies both the painting and the scene.

A title can also include fields accessed through an ordinary record pointer. Instead of typing a person's name into a second field just for the title, use the fields offered in the title-mask tree for the linked Person. For example, a mask element in the documented format `<span class="editor-theme-code">[personpointer].[Last name]</span>` reads a surname from the referenced record. Build your actual field path with **Insert Fields**, rather than assuming its spelling. Use fields from the parent for a child record, and test long names, missing values and repeated links. When a linked record changes independently, verify whether the titles that refer to it need rebuilding.

A person mask such as `<span class="editor-theme-code">[Family Name], [Given Name(s)]</span>` is helpful for alphabetical sorting in databases whose naming conventions suit that order. A document title might include its identifier and date; a chapter title might include the referenced book and a page range.

A limited set of simple HTML formatting tags can be used in constructed titles, including bold emphasis, italics, underline and superscript. Keep the markup well formed and the title understandable without formatting. Check the result in search, pointers and the output contexts where it is used; unsupported tags may be stripped. Do not use a restricted or sensitive field in the title unless you have checked how that value is exposed in the intended display contexts.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-08/scaled-1680-/C2Gimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-08/C2Gimage.png)

### Check and rebuild titles

Use **Admin → Verify Title Masks** to check the masks. After changing a mask, use **Admin → Rebuild Record Titles** to recalculate titles and update those that have changed.

This function recalculates all the constructed (composite) record titles, compares them with the existing title and updates the title where the title has changed (generally due to changes in the title mask for the record type). At the end of the process it will display a list of records for which the titles were changed and a list of records for which the new title would be blank (an error condition).

Note. To check the validity of title masks, see Administration | Verify Title Masks.

## 5.8 Reuse structures from other databases (Browse templates)

As explained in Chapter 3, Heurist databases need not be designed independently of one another. **Design → Browse templates** allows you to borrow structure selectively from another database registered with the Heurist service. You can start with a carefully developed model and adapt it to your project, while retaining the shared concepts which make databases interoperable.

The term *template* here refers to a set of structural definitions, not a copy of somebody else's research data, users or entire database. It is quite different from cloning a database or importing records from a spreadsheet. See Chapter 6 for importing data into an already defined structure.

<span style="background-color: rgb(255, 255, 255);">If two definitions have the same label, compare their descriptions and concept codes to check whether they represent the same thing.</span>

### Select and import definitions

1. Open **Design → Browse templates**. Browse or search for the registered database containing the relevant definitions. A colleague's registered database, a model prepared for a particular community or the Heurist core definitions may provide a suitable source.
2. Examine the available record types and their descriptions. Inspect the fields within the desired type. The browser distinguishes definitions that already exist in your database from those which are missing (for example existing base fields are shown in grey).
3. Select the definition(s) you need and start the structure import. Review the proposed connected structure, not only the selected type. A useful definition may depend on further record types, base fields, vocabularies or terms required for its links and choices to work.
4. Once the definitions have been imported, use **Design → Record types**, **Base fields** and **Vocabularies** to examine the result. Use concept codes to distinguish shared definitions from similar-looking local ones; the same label does not guarantee identity.
5. Create one or two representative test records using the imported definition. Show hidden fields in Modify structure, set the help, local names, requirements and layout to suit your project, and inspect its links and constructed title. Retain the general meaning of the imported concepts. If you actually need to represent another concept, create a different definition.

### Imports can bring in dependent structures

For example, the IIIF tools use interrelated record types for Annotation, Manifest and Canvas. The Chapter 8 IIIF instructions describe importing the necessary definitions from `<span class="editor-theme-code">Heurist_Core_Definitions</span>`: selecting IIIF Annotation also brings the related Manifest and Canvas types where required. This is a practical example of why a structure import can contain more record types than the one you initially selected.

Similarly, if you borrow a model for recording a production, you may need linked definitions for the play, venues and performers, role vocabularies and appropriate pointer fields. Inspect the resulting dependencies to see how they are intended to work together.

### Adapting and sharing templates

It is quite legitimate to remove or hide fields you do not need, add more specialised fields, reorganise the form and change the local labels. Avoid repurposing common record types and base fields to mean something completely different, or creating near-duplicates solely to use different wording. Inspect existing populated fields and any definitions already shared with other record types before altering them. For important system functionality, use the appropriate standard definitions rather than redesigning them simply because the form looks similar.

A database can be registered through **Design → Setup → Register** to make its structure discoverable for reuse. Good descriptions of record types, fields and terms make the borrowed structures much easier for other researchers to understand. Registration and database administration are covered in Chapters 3 and 10.

## 5.9 Configure workflow stages

Database structure describes what information is recorded and how the different records connect. **Workflow stages** describe the progress of a record through the work of a project and can associate actions with changes of stage. This is particularly useful in a collaborative, evolving research database where information may be entered, checked, corrected and released by different people.

Workflow stage is distinct from the ordinary content of a record. For example, the term *Incomplete* might describe the condition of an artefact, whereas *Awaiting review* describes the stage of its catalogue record. Similarly, a date of publication records a historical or project fact; a workflow action may change whether the record is available to the public.

Open **Design → Setup → Workflow stages** to manage rules for changes of stage. Heurist supports rules affecting record ownership, access restriction and visibility, and email notifications. See the workflow entry in Chapter 3 and Chapter 10 for the associated workgroup and visibility settings.

An illustrative arrangement for a catalogue (not a preconfigured Heurist workflow) might be:

<table id="bkmrk-stagewhat-the-stage-"><colgroup><col></col><col></col><col></col></colgroup><tbody><tr><th>Stage

</th><th>What the stage means

</th><th>Possible associated action

</th></tr><tr><td>In preparation

</td><td>Information is still being collected or transcribed

</td><td>Keep the record within the contributing team.

</td></tr><tr><td>Awaiting review

</td><td>The contributor considers the entry ready for checking

</td><td>Notify the designated reviewers; if appropriate, assign ownership to a reviewing group.

</td></tr><tr><td>Returned for correction

</td><td>More evidence or a correction is needed

</td><td>Notify the contributor and retain non-public visibility.

</td></tr><tr><td>Approved for release

</td><td>The record has been checked and is suitable for dissemination

</td><td>Apply the intended public or restricted visibility according to the project's access policy.

</td></tr></tbody></table>

### Design and test the rules

- Agree the meaning of stages with the project team and keep the number manageable. Decide what should happen when a record changes stage, including when a record returns for correction.
- In the Workflow stages setup, review the available stage and rule definitions and configure only the behaviours which match the agreed process. Ownership, access to a record, and field-level restrictions are different; an approved record need not make all its fields public.
- Make sure the intended workgroups and users exist before configuring transfer of ownership or notification. Email notifications also depend on a working mail configuration.
- Try the resulting workflow with a test record as an ordinary contributor and as a reviewer. Check who can edit or view it after a stage change, including the view of a non-logged-in visitor where publication is involved. Verify that notifications go only to the intended recipients.
- Test the handling of changes to already approved records, and avoid applying publication rules to existing records in bulk without checking what will become visible.

Required fields and integrity checks are useful for assessing completeness, but do not by themselves establish that research evidence has been reviewed or that a record is suitable to publish. Workflow rules complement, rather than replace, a project's editorial procedures. The administration chapter deals with permissions and accounts in detail; this section is concerned with their role in database design.

## 5.10 Document, verify and export the structure

Documentation is part of the database design, not something to postpone until the end. Write the record type description, field help and term definitions as you design and test them, even if you are currently the only researcher using the database. For more complex fields, record units, reference standards, allowed values, treatment of missing or uncertain evidence, and the reason a particular connection is modelled in that way. These descriptions also help someone reusing or archiving the database interpret its meaning.

Before handing the database to another researcher, ask them to enter a typical record using only the instructions on the form. If they have to ask which date to use or how to distinguish two roles, add that information to the field help.

### A final check after a structural revision

- Is each significant entity recorded once and linked from the records which refer to it?
- Are fields separate where their individual values need to be searched or analysed? Are values grouped when they describe one occurrence or component?
- Have you reused suitable base fields and terms without altering their established meaning?
- Do the requirement, repeatability, target types and vocabulary permit the real cases found in your data, including uncertainty and missing information?
- Can contributors identify a record through a meaningful constructed title and find it from its connected records?
- For a database which already contains data, have you checked populated fields, old values, relationships, derived fields and queries before and after the change? Run **Admin → Verify integrity**, check calculation fields and titles, and inspect representative results and published output as appropriate.
- Are help texts, structure descriptions and editorial procedures current? Can the database be understood and used by someone else?

Continue to refine the model as new material reveals problems, rather than trying to anticipate every possible type of record in advance. Aim for clear, useful structures that can evolve without losing the meaning of information already recorded.

Use **Design → Download → Structure (Text)** for a readable description of the database or **Structure (XML)** for a machine-readable version. To review usage figures for a single record type, export the field list as CSV from the navigation panel.

A structure export is valuable for documenting a model and comparing versions; it is not a backup of all records and files. Use the archive/safeguard facilities described in [Chapter 9: Publishing and database archiving](https://docs.heuristref.net/books/understanding-heurist-2026-vsn-7/page/09a-publishing-websites-and-database-archiving) and the administrative tools described in Chapter 10 for appropriate backups. Archive packages include structure and descriptions, so the field and term documentation you create now remains useful beyond the life of the working database.

**Hints and examples of good structure**

**Proposal** @todo: need examples @todo: Keep fields separate EG family and given names

1. **Clarity and Simplicity**
    - A well-designed structure should be clear and simple. Avoid overloading forms with too many fields. Use tabs and collapsible blocks to organise fields in a logical and intuitive way. Each field should have a specific purpose and contain only relevant information.
2. **Strategic Use of Hidden Fields**
    - Hidden fields are useful for storing additional information that may be needed later without cluttering the user interface. For example, you can hide fields that are filled automatically or used for background processes.
3. **Reuse of Base Fields**
    - When creating fields, consider using base fields to reuse them in other record types. This ensures consistency and avoids data duplication.
4. **Organise Linked Data**

- For record pointer fields, ensure that the relationships between records are well-defined. This guarantees that information is easily accessible and remains consistent when updated or modified.

5. **Use Section Headings and Dividers**
    - Use section headings to divide forms into logical parts. This helps users navigate long and complex forms. You can also use horizontal dividers to visually mark sections and make the structure clearer.
6. **Use Default Values and Smart Increments**
    - For fields like serial numbers, use default values or increments to simplify data entry and ensure consistency in values.
7. **Controlled Data**
    - Use term lists for fields where only certain values are allowed. This prevents entry errors and ensures data consistency.

##### **Document your database**

Don’t cop out on writing proper help texts and descriptions of record types, fields and terms, even if you are the only person using the database.

A few extra minutes spent writing an explanation of the content of each field will ensure that the database is still interpretable way into the future, by you or by others if deposited in an archive (your descriptions automatically become part of the archive package). Do it as you are setting up the database, because you will never come back to do it later …

Keep a dated copy of the structure with your project documentation. A structure export describes the model. Keep a separate backup of the records and their files.