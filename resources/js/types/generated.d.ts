declare namespace App.Data {
    export type MediaData = {
        id: number;
        model_type: string;
        model_id: number;
        uuid: string | null;
        collection_name: string;
        name: string;
        file_name: string;
        mime_type: string | null;
        disk: string;
        conversions_disk: string;
        size: number;
        manipulations: Array<any>;
        custom_properties: Array<any>;
        alt: string | null;
        credits: string | null;
        caption: string | null;
        generated_conversions: Array<any>;
        responsive_images: Array<any>;
        order_column: number;
        created_at: string;
        updated_at: string;
        srcset: string;
        full_url: string;
        responsive_width: number | null;
        responsive_height: number | null;
        preview_url: string | null;
    };
}
declare namespace Modules.Content.Data {
    export type AssetData = {
        id: number;
        reference: string;
        container: string;
        path: string;
        basename: string;
        url: string;
        previewUrl: string;
        width: number | null;
        height: number | null;
        size: number | null;
        mimeType: string | null;
        alt: string | null;
        credits: string | null;
        focus: string | null;
        version: string;
        lastModified: number | null;
    };
    export type BlueprintData = {
        handle: string;
        title: string;
        tabs: Array<Modules.Content.Data.TabData>;
    };
    export type EntryAbilitiesData = {
        save: boolean;
        publish: boolean;
        delete: boolean;
    };
    export type EntryEditorData = {
        id: string;
        collection: string;
        site: string;
        sites: Array<Modules.Content.Data.EntrySiteData>;
        originId: string | null;
        values: Record<string, unknown>;
        originValues: Record<string, unknown> | null;
        overriddenFields: Array<string>;
        version: number;
        published: boolean;
        hasWorkingCopy: boolean;
        blueprint: Modules.Content.Data.BlueprintData;
        meta: { [key: string]: Modules.Content.Data.FieldMetaData };
        abilities: Modules.Content.Data.EntryAbilitiesData;
    };
    export type EntrySiteData = {
        handle: string;
        name: string;
        lang: string;
        entryId: string | null;
        published: boolean;
        isOrigin: boolean;
        hasWorkingCopy: boolean;
    };
    export type FieldData = {
        handle: string;
        type: string;
        display: string;
        instructions: string | null;
        localizable: boolean;
        required: boolean;
        validate: Array<string>;
        default: unknown;
        width: number | null;
        if: Record<string, string | number | boolean> | null;
        unless: Record<string, string | number | boolean> | null;
        config: Record<string, unknown>;
        groups: Array<Modules.Content.Data.SetGroupData> | null;
        sets: Array<Modules.Content.Data.SetData> | null;
    };
    export type FieldMetaData = {
        path: string;
        type: string;
        visible: boolean;
        required: boolean;
        inherited: boolean;
        readOnly: boolean;
        meta: Record<string, unknown>;
    };
    export type SectionData = {
        display: string | null;
        instructions: string | null;
        fields: Array<Modules.Content.Data.FieldData>;
    };
    export type SetData = {
        handle: string;
        display: string;
        group: string;
        icon: string | null;
        instructions: string | null;
        fields: Array<Modules.Content.Data.FieldData>;
        defaults: Record<string, unknown>;
    };
    export type SetGroupData = {
        handle: string;
        display: string;
        instructions: string | null;
        icon: string | null;
    };
    export type TabData = {
        handle: string;
        display: string;
        instructions: string | null;
        sections: Array<Modules.Content.Data.SectionData>;
    };
}
declare namespace Modules.Events.Data {
    export type Event = {
        id: number;
        name: string;
        startDate: string | null;
        endDate: string | null;
        description: string | null;
        excerpt: string | null;
        teaser: string | null;
        subtitle: string | null;
        pageId: number | null;
        url: string | null;
        calendarUrl: string | null;
        scheduleDisplay: string;
        showsDateComponent: boolean;
        showsTimeComponent: boolean;
        category: string | null;
        collection: string | null;
        attendanceMode: string | null;
        isOnline: boolean;
        isMultiDay: boolean;
        artists: Array<string>;
        locationName: string | null;
        street: string | null;
        postcode: string | null;
        city: string | null;
        latitude: number | null;
        longitude: number | null;
        organisationName: string | null;
        organisationSlug: string | null;
        organisationLogoPath: string | null;
        organizerStreet: string | null;
        organizerPostcode: string | null;
        organizerCity: string | null;
        organizerPhone: string | null;
        organizerEmail: string | null;
        organizerWebsite: string | null;
        headerImageUrl: string | null;
        createdAt: string | null;
        updatedAt: string | null;
        publishedAt: string | null;
        cancelledAt: string | null;
        archivedAt: string | null;
        deletedAt: string | null;
        subEvents: Array<Modules.Events.Data.Event> | null;
        parentEvent: Modules.Events.Data.Event | null;
    };
    export type EventsCollection = {
        id: number;
        name: string;
        publishMetaAt: string;
        isPreview: boolean;
    };
    export type Track = {
        id: number;
        name: string;
        color: string | null;
        items: Array<any>;
    };
    export type TrackItem = {
        id: number;
        title: string;
        start_date: string;
        duration: number;
        color: string | null;
        href: string | null;
        extras: Array<any>;
    };
}
declare namespace Modules.Management.Data {
    export type CreateOrganisationProps = {
        host: string;
    };
    export type EditOrganisationProps = {
        organisation: Modules.Management.Data.Organisation;
    };
    export type Organisation = {
        id: number;
        name: string;
        slug: string;
        description: string;
        logoPath?: string | null;
        headerPath?: string | null;
        createdAt: string;
        updatedAt: string;
    };
    export type StoreOrganisationRequest = {
        name: string;
        slug: string;
    };
}
declare namespace Modules.Parking.Data {
    export type ParkingArea = {
        id: number;
        name: string;
        slug: string;
        capacity: number | null;
        occupied: number | null;
        state: string | null;
        updated_at: string | null;
    };
}
