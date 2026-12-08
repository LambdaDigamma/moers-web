import { Navbar, NavbarItem, NavbarSection } from '@/components/ui/navbar';
import { usePage } from '@inertiajs/react';
import clsx from 'clsx';
import React from 'react';
import Event = Modules.Events.Data.Event;

export const EditEventNavigation = ({ className, ...props }: React.ComponentPropsWithoutRef<'nav'>) => {
    const event = usePage().props.event as Event;
    return (
        <Navbar
            {...props}
            className={clsx(className, '')}
        >
            <NavbarSection>
                <NavbarItem
                    href={route('events.edit', [event.id])}
                    current={route().current('events.edit', [event.id])}
                >
                    Allgemein
                </NavbarItem>
                <NavbarItem
                    href={route('events.venue.edit', [event.id])}
                    current={route().current('events.venue.edit', [event.id])}
                >
                    Ort
                </NavbarItem>
            </NavbarSection>
        </Navbar>
    );
};
