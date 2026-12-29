# Ch 02: Getting started with Heurist

Documentation rédigée le 07/11/2025 par Barbara Bonazzi, mise à jour le 03/03/2026 par Barbara Bonazzi, relecture le 26/03/2026 par Bruno Morandière

## 1. Steps to using Heurist

The following is a typical workflow for a new user managing their own database. Although created more than a decade ago (2016) the illustration is still largely accurate, although many new features, such as website generation, have been added:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/2lcimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/2lcimage.png)

### 1.1 Register as a user

Register via the [Heurist website](https://heurist.huma-num.fr/heurist/startup) or simply go directly to [HeuristAU.net](https://HeuristAU.net) (Australasia), [Heurist.Huma-Num.fr](https://Heurist.Huma-Num.fr) (Europe &amp; Africa), or a server provided by your local or national institution. North and South American users will probably find the Eurepean server faster than the Australian server; additional regional servers are under consideration (2027).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/kzIimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/kzIimage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/WY3image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/WY3image.png)

New users should click on the **Register** button and fill in the registration form:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/QEGimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/QEGimage.png)

**Note 1**: Server administrators may set up their server so that new registrations must be approved by them. In that case they receive an email requiring them to approve your registration and there may be some delay. Otherwise it is immediate.

**Note 2**: Registration is specific to a server; you will need separate registrations if you have databases on more than one server. Although your credentials (user name and password) are generally copied to each new database, the databases are independent, so you if you edit your credentials in one database you will end up with different credentials between databases.

### 1.2 Create database

#### 1.2.1 Tutorial

Please see the video tutorial: [https://www.youtube.com/watch?v=-lRjmkpQh4g](https://www.youtube.com/watch?v=-lRjmkpQh4g)

#### 1.2.2 After user registration: naming the database

Once you have filled in the registration form above you will be offered the opportunity to create a new database using the login information entered in the registration form. Should this fail due to a network outage

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/BZ9image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/BZ9image.png)

By default all new databases have the predefined record types, fields and vocabularies, and their connections and organisation into groups, which are defined in the Heurist\_Core\_Definitions database (this provides you with more than 80 pre-defined record types, more than 350 fields and vocabularies).

Below the Heusit\_Core\_Definitions database are displayed additional curated database structures (which also appear at the top of Design &gt; Browse templates). These will contain the same core definitions but then additional structures appropriate to a particular target domain. Additional templates are under development (2027).

<p class="callout info">If the Heurist Reference Index is unavailable, the core definitions will be loaded from a file in the Heurist code.</p>

<p class="callout warning">Note: The alternative database templates capability was added in September 2026 and has not yet been populated with template databases other than the small museums template created in the early 20-teens.</p>

The prefix (editable) identifies the owner but may be changed. We recommend retaining this prefix and using it for all your databases, so they appear together in the list of databases.

<p class="callout warning">Please keep database names concise and informative about the contents - do not exceed about 30 characters.</p>

Spaces, apostrophes and other special characters are not permitted in the database name. For spaces use underscores ( \_ ). Database names are case sensitive. ‘Lit\_study’ and ‘lit\_study’ are different databases.

<p class="callout info">When you click on “Create Database”, you will become the owner of this database (user # 2) and the administrator of the Database Owners group (Group # 1), with all rights on the database and content.</p>

#### 1.2.3 From within a Heurist database

If you already have a Heurist database, you can create a new database with **Admin &gt; New**.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/Zxsimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/Zxsimage.png)

For the naming conventions, see above.

When you click “Create Database”, you will be the owner of the new database (user # 2) and the administrator of the Database Owners group (Group # 1), with all rights on the database and content, even if you were not the owner of the database you are using to do this. Your login will be the same as on that database.

#### 1.2.4 Enter the database

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/IAcimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/IAcimage.png)

Click on **Get Started** to open the new database and login with the user name / password you entered .

Some databases may show additional functions such as institutional logins and the ability to request a login (which can be set in Admin &gt; Properties).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/U1Qimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/U1Qimage.png)

We suggest bookmarking the database so you can open it again easily (otherwise you need to search for it on the server through the root address such as [https://heuristau.net](https://heuristau.net) or [https://heurist.huma-num.fr](https://heurist.huma-num.fr)).

## 2. Heurist database: structure and interface

When you first open your database, you will see the **Database Overview** (it will not of course include your logo and description of the database - we strongly encourage you to enter these later so that your database is well documented).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/y12image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/y12image.png)

It can be closed by selecting any of the menu options and reopened via Explore &gt; Overview.

<span style="color: rgb(0, 0, 0);">----------------------</span>

**Explore page showing the functionality of different parts of the page**  
<span style="color: rgb(0, 0, 0);">Illustration from Version 4 (~2016) . Although outdated, this is still a useful summary of functions</span>  
[![embedded-image-WNW8hPti.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/embedded-image-wnw8hpti.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/embedded-image-wnw8hpti.png)

### 2.1 Predefined Structures (Record types)

All new databases contain by default predefined structures so that you can enjoy an initial fully-functional and significantly useful database in minutes (rather than days to months). We will show how this works later.

Nearly all the pre-defined structures can be freely modified at any time. With some restrictions (to maintain functions dependent on specific structural elements) you can remove things you don't want, add new elements and change existing ones, directly while editing the data.

Heurist is immensely flexible and **iterative** - you don't have to take all the decisions at the start, database structure can grow organically as you start to understand your data or publication needs, or extend your project.

<p class="callout info">In fact we strongly encourage you NOT to try and define everything from the start, but to start out with the simplest elements and then grow the structure and the database as you start to become used to it.</p>

The pre-defined elements (an evolving list) include:

- **45** well-structured **entity types** which are either used in many databases eg. **Person, Organisation, Place, Site, Structure, Document, Interview, Event, Life event, Story element, Media**, or have specific functions eg. mapping and timeline functions and the creation of websites;
- **25** correctly structured **bibliographic entity types** which can be used to create a bibliography but are more usefully used for synchronisation with the Zotero bibliography manager;
- **300 'base fields'** which can be adapted for a wide variety of uses from names to categorisation, handling media and geographic data, fuzzy dates and connections between records:
- **75** populated **vocabularies** with several thousand terms, including standard vocabularies such as BIBO, BIO, DCMI-TERMS, DCMI-TYPES, DOAP, FOAF, MUSIC, RDF AND SKOS including semantic references.

To see the existing structures, click on the **Design** menu (purple), then **Record types** and select, eg., the second group **People and Organisations** (the first group is an empty group as a convenience to hold the types you plan to use most often).

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/iYHimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/iYHimage.png)

<p class="callout info">**DON'T PANIC!** Some people panic because their database is already full of things they (think they) don't want. To simplify the database you may drag the things you don't want into the **Trash** (they will still be there if you later decide you need them, and they have little or no effect on the performance of the system).</p>

### 2.2 Tip: Multiple tabs

It's perfectly OK to open more than one tab on the same database, or more than one database in different tabs. This can be particularly useful when one wants to carry out modifications while doing searches in another window or to lookup information in another database. It's also useful for modifying a website design while fixing errors spotted in the database.

Note however that there is no automatic update of database structure between separate tabs, so it may be necessary to reload one or other of the tabs if structural modifications have been made eg. adding new fields or terms, and the changes do not appear in anoterh tab.

## 3. Main Menus overview

The principal features of Heurist are accessed through a standard menu/sub-menu layout on the left, and one or two panels on the right in which the menu functions are performed. Minor changes in these menus may occur as we improve workflows.

Each of the menu entries on the left opens a sub-menu of functions. We will explore these in the order **Admin** – **Design** – **Populate** – **Explore** – **Publish** as this represents a logical workflow (even though most users will go to and from between them).

 [![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/z0iimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/z0iimage.png)

### 3.1 Design

Use this to manage your database, including access to Standard Administration tools (depending on your access privileges), such as creating databases, managing users and groups, etc.

 [![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/zHoimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/zHoimage.png)![](https://heurist-doc.huma-num.fr/uploads/bf6d9716-514b-4379-befb-ed035b1026cd.png)

### 3.2 Explore

The **Explore** menu is in many ways the most important and most complex, since it is the one which comprises all the ways by which you can browse, search and use the data you have collected. Use these tools to create queries, filters, and faceted searches, to gain the most out of your data.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/IWPimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/IWPimage.png)

### 3.3 Populate

Use functions in this menu to import data from various formats. It also provides functions for remote data collection with satellite data collectors and the management of images and other files uploaded to the database or referenced on remote servers.

 [![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/JGqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/JGqimage.png)![](https://heurist-doc.huma-num.fr/uploads/d070066d-11b8-4eb7-8550-60e8997550f6.png)

### 3.4 Publish

This allows you to publish your data in a variety of formats, including fully interactive websites or standaloen web pages, as well as a variety of raw data formats such as CSV, JSon, KML, and GEPHI. Not the least of its functions is the creation of self-documenting, durable safeguard files to preserve copies of your database (including the website you have developed) or transfer it to another server.

 [![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/1TOimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/1TOimage.png)![](https://heurist-doc.huma-num.fr/uploads/2be4c37a-2437-4b99-96f7-22d10f42333c.png)

### 3.5 Admin

The **Database** section of this menu includes basic functions to manipulate databases (similar to the File menu on many programs). It also allows a database safeguarded from one server to be reloaded on the current server. **Manage Users** provides functionalities to organise collaboration through workgroups (see following section). **Utilities** provides a range of individual functions for verifying and refreshing the database. A final section links to a password-protected system management menu with functions for the staff running the server,

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/dGzimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/dGzimage.png)![](https://heurist-doc.huma-num.fr/uploads/7cb866d0-9c01-41e3-a1bb-707f7fd48c7e.png)

## 4. Collaborative work

### 4.1 Workgroups and Users

Heurist databases provide support for group work and collaborative projects. There can be many users, organised in different workgroups. Each record is owned by one individual <u>or</u> workgroup and only the owner/owner group can edit the data within the record.

<p class="callout info">Individuals are effectively a workgroup of one. They are numbered in sequence with workgroups. Workgroup 1 is the Database owners group. User ('workgroup') 2 is the database owner (the person who created the database. The database owner can be redefined by the owner to another user, see Administration, chapter 10).</p>

Heurist's security model for database access allows you to manage groups and users and their access permissions in a controlled and centralised manner.

A workgroup is any set of users (e.g. department, research unit, project group, clan group, initiated members etc.), who need to share or control resources. Users can be members of several workgroups. In order to share the ability to edit a particular record you and your colleagues must be members of the workgroup which owns the record.

You become a member of a workgroup if you create a new workgroup (you become an Admin of that workgroup and cannot be removed from it.) or if you are added as a member to the workgroup (by an Administrator of the workgroup). Workgroups and users can be added, edited and deleted (except workgroup 1 = Database Managers and User 2 = database owner).

Two types of access roles “administrator” or “member” are available in each workgroup. New users can also be added or imported from other databases on the server (Admin &gt; Import user).

Database structure can only be modified by administrators in the Database Managers workgroup, although other users can add terms to term fields (dropdowns) during data entry. The following table describes each group and the permissions for each role by group.

<p class="callout info">To assist with managing larger projects or guest access, limited rights can be assigned to individuals such as limiting them to read-only, data entry, adding records but not deleting or editing records.</p>

**Group 1: Database Managers :** The Database Managers Group is created by default for all new databases. The database creator is given the unique role of Owner (Group 2). A database can have only one Owner.

- **Administrator**
    - Add/edit/delete records and field definitions.
    - Clone, clear and delete the database.
    - Run all database administration utilities.
    - Carry out any tasks that the Administrators of individual groups can do   
        (whether or not the admistrator is a member of that group).  
        For example:
        - Add, edit and view records specific to any group.
        - Allocate users to any group (as Administrators or members).
        - Change record Ownership to any workgroup.
        - Register the database (only available to the database owner, user #2)
- **Member**
    - Being a member of the Database Managers group confers no special rights;   
        they have the same rights on the Database Managers group as members of any other group.

As well as having administration rights over this group, Administrators in group 1 are 'SuperUsers' and therefore have DBAdmin rights over Group 0 and all other workgroups, and can view and edit records owned by any group.

**Group 2 : Database owner**

**Group &gt;2: Workgroups :** Any number of additional workgroups can be created. ID 3 and ID 4 are created automatically and named “Other users” and "Website filters". The latter is intended as a starting poitn for filters (queries) which will be displayed on a/the website.

- **Administrator**
    - Add or remove members from that workgroup
    - Define or remove group tags.
    - Carry out other tasks (if any) specific to the group.
- **Member**
    - Make, edit and view all records owned by the workgroup.
    - Change workgroup Ownership of a record to another workgroup of which they are a member.
    - Find, add and delete workgroup tags to/from records.
    - Log into a database that has been restricted to a workgroup of which they are a member.
    - Enter records in the workgroup blog.
    - Manage Workgroups, such as viewing details for other members of the workgroup, but not adding or removing members.

**Group 0: All Users :** A notional group consisting of all logged in users. This confers only Member rights.

- Edit records which do not belong to a specific workgroup (the normal default for new records).
- View data in workgroup-owned records that are marked as viewable outside the workgroup (the normal default for new records).
- Bookmark visible records and create personal data such as tags, comments, reminders and notes, as well as saved searches and publication output.
- Create a database (of which they will become the owner).
- Create a workgroup.
- Run some database administration utilities.
- Export database definitions.

**Non-logged-in (public):**

The Heurist publication mechanism, designed for rendering Heurist data within public websites, bypasses the need to log in to view certain types of data. To be rendered in published output, the data must be marked as visibility = **Public**. Personal data created by a logged-in user is never viewable through this mechanism, and it does not allow any modification whatsoever of the database.

For advanced functionalities, adding new users, assigning workgroup memberships, importing new users, see **Chapter 10 Administration**.

### 4.2 Roles and Permissions

Access to a record is determined by:

- **Ownership:** This determines who can <u>edit</u> a record. The shared information may only be edited by members of the owning workgroup or user.
- **View:** This determines who apart from the owner can view the data in a record (i.e. record visibility).

**“Access”**: the access status of records in the database can be defined:

- at the database level for all new records (set in Properties)
- for each individual record (set on creation, data entry or recoding)
- for specific fields defined for a particular record type (set in Modify Structure)
- for a value in a specific record (set in data entry)

You can set the Ownership and visibility of a record individually. The default is any logged in database users are Owners (can edit) and can view. Ownership and view permissions should only be restricted for records which are private to a workgroup.

**Viewability** (Record is viewable by) can be set to:

- **Hidden:** Records are only visible to the owner (user or workgroup).
- **Viewable:** Any logged-in user can view the record. This is the defautltsetting for new records.
- **Pending:** This provides the same viewability as Viewable above, but 'flags' that the record is not available for Public viewing. For instance, if your area making edits to a record and haven't reviewed these yet. Records can be set to revert automatically from Public to Pending when edited.
- **Public:** The record (other than fields marked *restricted* or values temporarily marked as non-public) can be viewed by anyone (if exposed through an export, custom report, record viewer, map, or other form of listing or visualisation)

Any records you want other logged-in users to see can be made Viewable. They will not be editable by anyone who is not part of the Owner group - because <u>records are never editable except by their owner(s)</u>.

The default access for new records is set in **Design &gt; Properties**, in the **Behaviour** section :

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/OzJimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/OzJimage.png)

## 5. Database overview and properties

When you log in to or reopen a Heurist database, you are taken to the Explore menu and presented with the overview screen. The Explore menu offers a range of powerful tools for viewing, querying and filtering your data. In this introductory video, we look at some of the basic exploration tools built-in to the Explore menu, and also learn how to create a custom filter for more sophisticated analysis.

### 5.1 Overview

**Explore &gt; Overview** takes you to a summary of your database. This is also shown when you first open the database. The buttons and the list of the commonest entities on this page are clickable.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/Pefimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/Pefimage.png)

### **5.2 Database properties** 

Design &gt; Properties (or the **Edit Metadata** button above) takes you to the database properties form :

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/gLzimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/gLzimage.png)

Because this is a registered database it shows the metadata that is stored in the Heurist Reference Index on heuristref.net in the faint blue colored area.

If the database was unregistered, it would only show the following text fields:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/M9yimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/M9yimage.png)

For registered databases we strongly recommend clicking <u>Edit this metadata on the Heurist Reference Index</u>. The reference database gives you a form to edit a useful set of metadata. Once edited and saved there you may click **Save metadata locally**, which writes the metadata into your database so that it is an inherent part of the database documentation (which will be written in safeguard files or when the database is moved between servers).

When basic metadata has been entered and a database is subsequently registered, the Heueist Reference Index metafdata form will be opened and pre-populated with the basic metadata already in the database (if any).

<p class="callout info">We strongly recommend registering any database being used for serious work at any level (not simple test databases) and filling in the metadata. This will allow them to be found through searches and will allow sharign of database structure elements. It is also a prerequisite for database cloning.</p>

#### Additional settings

“**Synchronisation and indexing**”, “**Behaviour**”, and “**Incoming / Outgoing email**” on this form allow the setting of a range of behaviours which apply to all users.The lower part of the form provides numerous settings:

##### Zotero, Nakala and digital media

See **Chapter 6 : Populating the database**, for detailed explanations.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/vVDimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/vVDimage.png)

##### Languages, behaviours and places

This section describes the languages which can be used in the database, which also determines the language drpdown appearing on published websites. Most of the rest are sundry behaviours. The last item allows record types other than Place to be treated as the geographic location of a record and mapped without having to specifically designate the geographic data in the record for mapping.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/z4cimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/z4cimage.png)

##### Mail handling

These functions were developed in version 3 and have not been adequately tested or maintained. Contact the Heurist team if you think they might be useful to you.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/L1iimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/L1iimage.png)

#####   


### 5.3 User preferences

**Design &gt; My preferences** allows one to set up a range of settings which apply to your use of Heurist; they do not affect other users.

<p class="callout info">As user preferences are stored in your session variables on your web browser, it is important to check the “Keep me logged in for a month” (which is extended each time you log in from the same computer within one month) so that they are remembered. </p>

The form has several sections:

##### General settings

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/1Dqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/1Dqimage.png)

**Bookmarklet :** This function still exists but we do not recommend using it as it only picks up very basic information, not highlighted text, on https:// pages (it was developed before https:// was common). It does capture hightlighed information on http:// web pages displayed in the browser (including a bookmarks file and search list, such as Google) and analyse it for bibliographic information. Drag bookmarklet to your browser toolbar then click when on a web page.

**Main record viewer :** Selects the default layout used when displaying an individual record between the standard Record view and any defined custom reports. The chosen format will apply to ALL record types. More specific choices can be made from the Custom report control o nteh standard Record View page.

**Use constructed titles for relationships** rather than relationship-specific formatting **:** Displays relationships using automatically constructed titles instead of specialised formatting for each relationship type.

**Base font size :** Sets the standard font size used throughout the Heurist interface. The example text shows how the selected size will look. Typical sizes are 10 - 12 point but may be increased if you find text too small. Large font sizes are likely to throw out formatting of some screens.

##### **Mapping**

Used to set the general characteristics of the Leflet mapping library used in the main interface.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/aANimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/aANimage.png)

**Map marker clustering – grid pixels :** Groups nearby map markers into clusters to reduce clutter. The pixel value determines the size of the grid used to group markers. Where you have a lot of records appearing on a map/location, this option lets you show them as clusters (with record count) instead. Settings are: Grid pixels - the higher the number the greater the separation between clusters. Min count - the minimum number of record needed at a location to form a cluster.

**Stop clustering closer than (rollover for explanation) :** Determines the map zoom level at which marker clustering stops and individual markers are displayed. Map zoom level is determined by the map tiling system - it's a little hard to explain concisely, the best approach is trial and error - 1 will never cluster, 18 will always cluster, 12 is reasonable compromise.

**Derive location of entities w/out coordinates from connected Places :** Allows Heurist to obtain the location of records without their own coordinates from associated Place records.

**Controls :** defines the controls to appear on the map

**Map popup template :** Selects the custom report template used to display information when a user clicks a marker on the map. Show on rollover checkbox determines whether the map popup is displayed when the user moves the mouse over a marker, rather than requiring a click.

**Symbology for results (aka Current Query) on map :** Defines the appearance of map markers representing records in the current search results. Click on <u>open editor</u> to use a map symbology editor to fill the field.

**Symbology for selection on map :** Defines the appearance of map markers representing records selected by the user. Click on <u>open editor</u> to use a map symbology editor to fill the field.

##### **Filter**

Used to set behaviours particularly for filters/searches, result lists and viewers on the Explore page

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/I7dimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/I7dimage.png)

**Filter string to apply when loading main page :** Specifies a search filter that is automatically applied when the main Heurist page opens. It can be simple (the default is modified in last week in descending date order) or quite specific as in this case.

**Include current filter in URL for page :** Includes the current search filter in the page URL, making it possible to bookmark or share a link that retains the filter.

**Page size for display of search results list :** Sets the maximum number of records displayed on each page of a search results list. Larger values may slow down searches, particularly in large databases. Despite the indication, 1000 is generally acceptable.

**Limit lines in interactive custom report output :** Sets the maximum number of lines displayed in interactive custom reports. This limit applies to the Heurist interface, not external calls. It is best kept small sicne increasing it will slow down testing when developing reports.

**Limit objects on interactive map/timeline :** Sets the maximum number of objects displayed simultaneously on interactive maps and timelines. Larger numbers may affect performance or cause the browser to seize up. This limit applies to the Heurist interface, not external calls. It is better to apply filters to obtain smaller subsets and display them as separate map layers which can be tuned on and off.

**Show My Bookmarks in navigation :** Displays the user's personal bookmarks in the navigation interface. This should only be enabled when using bookmarks in a shared database. Bookmarking was an early feature of Heurist but is probably not of great relevance today.

##### **Other**

Other display settings

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/NkRimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/NkRimage.png)

**Default to recent records search when editing pointer fields (otherwise All Records) :** When editing a relationship or pointer field, initially displays recently accessed records rather than searching across all records in the database.

**Interface colour scheme (detailed) :** Allows customisation of the colours used throughout the Heurist interface. Use the <u>open editor</u> link to open a form which allows easy editing of the colour specifications.

**What type of images to display in record viewer :** Determines whether to display or hide images in linked records when viewing a record. Showing them can be useful when images are stored as multimedia records linked to the main types of entities in the database.

**Display images inline by default in the record editor :** Controls whether images are displayed directly within the record editing interface rather than only being accessible through image controls or links. The \[select\] button allows selection of the record types to which this behaviour should be applied.

**Interface language :** Sets the language used for the Heurist interface. Values available depend on the languages into which the interfac e has been translated. The translation will only apply to text which has been translated, other parts will remain in English. The interface can also be translated simply by right-clicking on one of the main pages and selecting Google translate - it does a reasonable job.

####   
5.3 Visualise database structure

You can view the structure of your database as an interactive network graph. This view is especially useful if you want to understand how different record types in your database are related to one another.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-12/scaled-1680-/1Mvimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-12/1Mvimage.png)

Click **‘Visualise’** in the Design menu to access the network visualisation. To generate the graph, you need to choose which record types to display in the list in the panel on the left. Initially all record types in the first record type group are selected

Generally, it is best just to visualise a few record types at a time—the graph can get very busy if you show too many types. To choose which record types to display, click the dropdown at the top left of the visualisation:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/47wimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/47wimage.png)

Click the ‘show’ checkbox next to each of the record types you are interested in.

[![igbimage.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/7yQigbimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/7yQigbimage.png)[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/igbimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/igbimage.png)

To move the visualisation around, click in the whitespace and drag with your mouse. You can also click and drag the displayed record types. Click the ℹ️ icon to view more information about each record. Click the ✏️ icon to modify the record type.

If you hover over a connection between two records, you will see information about how these records are connected to one another. For example, in this database a ‘Person’ can be related to a ‘Place’ in three different ways: the Place might be the Person’s place of birth, the Person’s place of death, or it might be a Place where the Person held a political office. Each of these relationships—place of birth, place of death and political office(s)—is a field in the ‘Person’ type, and can be seen in the data entry form for a ‘Person’.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/AOqimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/AOqimage.png)

####   


## **EDITED TO HERE BY IAN 29/12/2026**

### 5.4 Simple Filters

Heurist comes with some simple filters pre-configured, so that you can do some basic data exploration at the click of a button:

#### 5.4.1 See Recent Changes

You can filter out older records, and just show records that have been entered or edited in the last fortnight. To do this, click ‘recent’ at the top of the Explore menu. This can be useful while you are in the data entry phase of your project, when you want to see the records you’re currently working with.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/aiLimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/aiLimage.png)

#### 5.4.2 See All Records

To view all the records in your database in one long list, click ‘All records'

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/A3aimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/A3aimage.png)

#### 5.4.3 Filter by record type/entity

To see all the records of a particular type, hover over ‘Entities’. This will bring up a list of all the record types currently used by your database (e.g. Place, Person). Click on the record type you are interested in to see all the records of that type.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/pCDimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/pCDimage.png)

#### 5.4.4 Finding records quickly

There are several options to quickly find useful sets of records (entities).

- *Entities* gives immediate access to a search by each of the record types in the database.
- *Saved filters* has, by default, 
    - *Recent changes* (within the last week)
    - *All (data order)*.
    - Whatever filters you have created and saved.

These are also accessible at all times through the small \*Navigate \*menu under the top level coloured menus.

Click on **Recent changes** and edit the string in the filter box (behind the eye symbol) to change week to hours, days, months, years or for more than one and then save as an additional filter.

**All (date order)** shows the most recently modified records at the top.

### 5.5 Help menu

Situated at top right of the screen:

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/NGFimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/NGFimage.png)

**HELP (web links, open in new tab)**

- **Documentation** takes you to the online help, which is a searchable version of this user manual.
- **Understanding** Heurist takes you to this user manual.
- **Heurist Network website:** the Heurist project website
- **Roadmap:** a guide to our plans for Heurist development over the next 12 months or so. It is generally updated annually.
- **Feature history:** a compact list of all the changes made to Heurist month-by-month since 2016. It is generally updated once every 6 – 12 months

**CONTACT (popup or email links)**

- **Bug report / feature request:** sends the development team an email with the user’s message and information about the browser in use, the database, the software version and the user’s email address.
- **Heurist team:** compose an email to the Heurist team (management and support)
- **System administrator:** compose an email to the administrator of the server running this database
- **Acknowledgements:** acknowledgements of people, software and graphics used in this project
- **About:** information about the current version and licencing of this software

### 5.6 Personal profile menu

Situated at top right of the screen:

![](https://docs.heuristref.net/loading.gif)[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/R6Iimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/R6Iimage.png)

**My preferences** displays the **User preferences** form to manage your Heurist environment.

- **Manage tags**: The Manage Tags option lets you edit and remove all of your tags in one place. Tags are personalised terms created by a Heurist user and can be added when creating or editing a record (one you own or have bookmarked).

The Manage Tags dialog lists all tags you have created, by usage (default).

- The Sort button toggles between By Usage and Alphabetically.
- The number shown for a tag is a tally of the number of times that tag has been used.

To change the tag names, edit them as required and click Update Tags. For example, if you change 'History' to 'Historical Studies', all the bookmarks tagged 'History' will now be tagged 'Historical Studies'.

To replace a tag, click the replace option for that tag, select an alternative tag and click Replace.

To delete a single tag, click the Delete icon for the tag.

To delete multiple tags: select the checkbox for each tag you wish to delete and click Delete Selected Tags.

<p class="callout warning">Remember to click Save Edits when complete </p>

- **Manage reminders**: The Manage Reminders option lets you view, edit and remove any reminders you have set via the **Reminders section** in the righthand panel of the data entry form.

To remove a reminder, click the Delete icon next to it.

To edit a reminder, click on the reminder record title.

This opens the Reminder form, where you can change the reminder details.

<p class="callout warning">Remember to click Save Edits when complete </p>

- **My user info**: displays your user profile for editing, described in detail under **Manage Users** @todo:link
- **Workgroups**: displays the workgroups editing form (for workgroups of which you are an administrator), described in detail under **Manage Workgroups** @todo:link
- **Users**: displays the form for editing users (if you are a database administrator), described in detail under **Manage Users** @todo:link
- **Import user**: allows database administrators to browse to another database and add user profiles from that database to the current database.
- **Log out**: logs you out of the database and changes to Log in, allowing someone else to log in on this browser.

### 5.7 Ticket system

Heurist is the product of working with a very large number of projects over a period of two decades. We greatly value feedback about possible improvements, bug reports or just things which annoy you. Please do not hesitate to send us bug reports and feature requests using the ticket system which is available in the top bar of the Heurist interface and in the Help menu.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/68himage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/68himage.png)

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/w7Bimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/w7Bimage.png)![](https://docs.heuristref.net/loading.gif)

**Help &gt; Ticket (bug report / feature request)** allows users to report bugs or issues encountered when using Heurist, or send comments, feature requests and enhancements to the Heurist development team (general queries can be sent to the team via the page on [Heurist Network Association](https://heuristref.net/Heurist_Contacts/web/5417/10746)). There is also a link to report bugs or requests a the top of the data entry form.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/9q5image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/9q5image.png)

Please provide a screenshot (you can insert two in this form) as this is very helpful in understanding the source of bugs. The function automatically reports the server and database in use, the web browser version and your email address.

<p class="callout info">You can insert screenshots from the clipboard while editing the text fields with Ctrl-V or Cmd-V (you do not need to click on the image box). To insert a second screenshot, click on the + sign to get a second image box before inserting</p>

## 6. Modelling your Data

There are several different kinds of database, but the most widely used is the relational database. You will be familiar with relational databases if you have ever worked with Microsoft Access, FileMaker, MySQL or Postgres.

In a relational database, the data is organised into tables. In a table, each row represents one *record*, and each column represents an *attribute*. Every row of the table has exactly the same structure, which any Humanist will immediately recognise as somewhat out-of-sync with the nature of Humanities data! Here is an example of such a table, to represent a CD Collection:

<table id="bkmrk-id-artist-cd-1-the-b"><colgroup><col></col><col></col><col></col></colgroup><tbody><tr><th>ID

</th><th>Artist

</th><th>CD

</th></tr><tr><td>1

</td><td>The Beatles

</td><td>Abbey Road

</td></tr><tr><td>2

</td><td>Oumou Sangaré

</td><td>Mogoya

</td></tr><tr><td>3

</td><td>Hariprasad Chaurasia

</td><td>Jugalbandi

</td></tr></tbody></table>

This way of representing data is ideal for data that is tightly structured, highly standardised, voluminous and constantly changing, such as transaction records in a bank. But it is difficult to use in Humanities research. To use a relational database, you need to carefully design each table in advance. If you are trying to represent a complex entity such as a person, artwork, or historical event, it may be necessary to create many tables just to describe individuals. If you want to change the database, you need to edit the 'schema' that defines all the tables. Such technology is not suited to Humanities research, where data is loosely structured, typically low-volume, has many missing values and is characterised by many connections between entities. For this reason, Heurist has elements of both a relational database and a 'graph’ database, and broadly speaking is what is called a NoSQL database (although it is built on top of the world’s most widely used Open Source relational database, MySQL).

You don't need to worry about *tables* and *columns* in a Heurist database. Instead, you decide what kinds of ***entities*** or ***record types*** you need, what ***properties*** or ***fields*** they need, and what ***record pointers*** or ***relationships*** should exist between them.

A Heurist database is best understood by a diagram which identifies the different entities in the database, and shows how they are related. You can actually generate such a diagram of your database using the [Visualise](https://heuristref.net/h6-alpha/viewers/smarty/hclient/widgets/cms/Visualise.html) tool.

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-10/scaled-1680-/FHhimage.png)](https://docs.heuristref.net/uploads/images/gallery/2026-10/FHhimage.png)![](https://heurist-doc.huma-num.fr/uploads/ded98d6a-094d-4042-bb56-7bdb6af75ed1.png)

**Diagram of a Graph Database (Wikimedia Commons)**

### 6.1 Iterative modelling

Heurist makes it easy to model your data in this way. Unlike most database systems which require extensive advance analysis to set up a data model and work out all the connections, lookups, fields etc. (since everything must be defined in advance to avoid expensive and delaying reworking of the structure and programming), we strongly encourage a highly iterative approach in which one only sketches the broad outline and the detail is filled in as you go along. A simple high-level overview model can often be set up in a matter of hours, or even minutes. Let's take the case of a study of travel and trade (by ship) between Mexico and the USA in the 19th century.

#### 6.1.1 **Break your problem domain up into distinct** ***entities***

Start by identifying all the **entities** which make up your domain: people, organisations, cultural groups, places, events, documents, images, albums, series, compositions/movements, plays/acts/scenes.

Pay particular attention to defining component parts or variants which may need a specific set of descriptors (attributes) such as instances of education or service (described by institution, degree, unit, rank, dates etc.) or variant attributes for different types of structure, object or event. These will typically be modelled using a **child record pointer** @todo:link.

**Entities** First we make a list of the entities we are likely to need

<p class="callout info">*Note that Heurist typically refers to these as Record types for historical reasons - when first designed we thought that this term was more familiar to researchers used to MS Access and other databases than the term Entities*. </p>

For example you migth make a list like this:

- - Ships
    - Ports / places
        - end (per voyage)
        - start,
        - port-of-call,
    - Voyages
    - People
    - Organisations
    - Roles of people
        - passenger
        - crewman,
        - engineer,
        - captain,
        - purser,
        - navigator,
        - pilot,
    - Roles of organisations
        - receiver
        - charterer,
        - owner,
        - insurer,
        - shipper,
    - Units of cargo
    - Illnesses (events of illness applying to an individual)
    - Outbreaks (events of the same illness applying to many individuals on a voyage)
    - Epidemics (events of an illness at large in a broader community)

This will take a few minutes, but it is time worth spending. We can add more later if needed.

#### 6.1.2 **Define the** ***connections*** **that you expect to see between entities**

Heurist makes it very easy to define connections between entities through simple connection fields (Record pointers and Relationship markers) in the data entry forms.

**Connections**

Then we can think about how these connect

<p class="callout info">Note that there may be 'edge-cases which are not covered, such as change of ship within one voyage, but one should never make a 'perfect' model; some 'reasonable case' assumptions should be applied which are acceptable because there is noise in the data in any case.</p>

- A voyage is connected to a specific ship
- Voyages are connected from a start port to an end port with a series of intermediate ports
- Voyages are connected to people who have a role over a specified time period (or voyage/voyage segment). Connecting people to the voyage/segment is better than connecting them to the ship, because the ship may participate in many voyages but roles can change.
- Cargo is loaded at one port and unloaded at another
- Illnesses are connected to people with dates of illness
- Outbreaks are connected to a voyage (or segment) with dates and to people who became ill

#### 6.1.3 **Define the** ***fields*** **(attributes) that you wish to describe for each entity type**

Heurist provides all the normal field types plus some less common ones, such as fuzzy dates, geographic objects, file/image fields (local, remote, media streams and IIIF) and the previously mentioned connection fields.

**Attributes**

Finally we can consider the basic attributes of these entities (the may be others which apply to specific projects and can be added later):

- - Ships have
        - tonnage, etc.
        - name,
        - type,
    - Voyages have
        - possibly a name.
        - start date
        - end date,
    - Ports have
        - location
        - name
    - People have
        - Some may vary across time/voyage/segement.
        - gender,
        - name,
        - profession etc.
    - Illnesses have
        - outcome and other possible information eg. treatments
        - name,
        - start and end date,
    - Outbreaks have
        - other info such as notes.
        - name of illness,
        - start and end dates,

We can now start creating our database with no further work. It is probably a good idea to draw up a simple entity-relation diagram such as the one below, but it is not even necessary. Once the database has been created you can get Heurist to show an entity=relationship diagram with Design &gt; Record types &gt; Visualise.

@todo: Insert the voyaging entity-relationship type

### 6.2 General pointers for good database design

We recommend re-using generic (base) field types (e.g. Name/Title, Primary/preferred image, Short Summary, Start date, end date etc.) and to reuse the same base field type for similar purposes in different record types. This reduces complexity since you are using one field definition for several record types in place of one for each. It also promotes equivalence between similar fields in different record types.

For example, the title of a book, a chapter, a journal article or a painting, the name of a building, a historical site, a person or an organisation, can all use the same field definition and are generally used as a main component of the record’s **constructed title** @todo link.

Similarly, primary image, short textual summaries, geographic locations, attached files, URLs and dates typically use the same field definition for which special handling has been developed (e.g. the display of primary images in record views, dates in timelines, geographic locations on maps). Even if you do need to create a new field definition, try as far as possible to reuse this between record types, for the same reasons as above.

#### 6.2.1 Iterative design

If you decide to change your data model later you can update the record/field types, without having to rebuild the database or re-enter data. In this way the database can grow as your research progresses. Changing database definitions does not invalidate existing data. There are, however, a few restrictions on changes to your record structures:

- If you remove a field, then the data will no longer be visible in certain views. However the data is never lost (unless you check an additional box asking to have the data removed), and reinstating the base field (which cannot be deleted if there is data associated with it) will reinstate the data.
- Only certain changes of field type are possible. For instance, you cannot convert text fields directly to term fields (controlled lists). To do so you will need to export a CSV file, create a new (terms) field and reimport the data into the terms field; the values read will create new terms in the vocabulary attached to the field. Overlapping terms may then be combined in the Vocabularies editor.

### 6.3 Populating the database

Once your database has been created, data can be entered manually through the standard date entry form. They can also be entered in bulk by importing data sets such as spreadsheets (exported as a CSV file), Json or XML (transformed from another data system) or KML (geographic data typically from a GIS or mapping system), from structured or semi-structured data collections, and by harvesting data (e.g. web links, text and emails). Zotero bibliographies can be synchronised into a Heurist database and external databases can be searched to bring in data.

The process of manual data entry will be discussed at the same time as the setup of data structures, since the two can be done together so that you can test out and evolve the structure with real data rather than having to plan everything on paper in advance.

Bulk import of data from spreadsheets and other sources is discussed in chapter 6 - Populating the database.