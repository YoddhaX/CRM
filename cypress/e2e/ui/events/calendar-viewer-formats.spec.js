/// <reference types="cypress" />

/**
 * Browser coverage for configured date/time formats in the JavaScript
 * calendar event viewer (follow-up to #15040, issue #15080).
 */
describe("Calendar event viewer configured formats", () => {
    const ADMIN_USER_ID = 1;
    let timedEventId;
    let allDayEventId;
    let originalLocale;

    const setAppLocale = (value) =>
        cy.makePrivateAdminAPICall("POST", `/api/user/${ADMIN_USER_ID}/setting/ui.locale`, { value }, 200);

    before(() => {
        cy.useChurchTimeZone();
        cy.makePrivateAdminAPICall("GET", `/api/user/${ADMIN_USER_ID}/setting/ui.locale`, null, 200).then(
            (res) => {
                originalLocale = res.body.value;
            },
        );
        cy.makePrivateAdminAPICall(
            "POST",
            "/api/events",
            {
                Title: "Viewer 24h Timed Event",
                Type: 1,
                Start: "2030-06-11T22:00:00",
                End: "2030-06-11T23:00:00",
            },
            200,
        ).then((res) => {
            timedEventId = res.body.eventId;
        });
        cy.makePrivateAdminAPICall(
            "POST",
            "/api/events",
            {
                Title: "Viewer All-Day Localized Event",
                Type: 1,
                Start: "2030-06-15T00:00:00",
                End: "2030-06-16T00:00:00",
            },
            200,
        ).then((res) => {
            allDayEventId = res.body.eventId;
        });
    });

    after(() => {
        cy.useHostTimeZone();
        cy.cleanupEvents([timedEventId, allDayEventId].filter(Boolean));
        if (originalLocale !== undefined) {
            setAppLocale(originalLocale);
        }
    });

    it("honors day-first date and 24-hour clock in the JS viewer", () => {
        cy.adminRequestLogin();
        cy.visit("event/calendars");
        cy.get("#calendar [data-date]", { timeout: 20000 }).should("exist");

        cy.window().then((win) => {
            win.CRM.systemConfigs.sDateFormatLong = "d-m-Y";
            win.CRM.systemConfigs.sDateTimeFormat = "DD/MM/YYYY HH:mm";
            const calendar = win.CRM.fullcalendar;
            calendar.gotoDate("2030-06-11");
        });

        cy.contains(".fc-event", "Viewer 24h Timed Event", { timeout: 15000 }).click();
        cy.get(".bootbox, .modal.show").should("be.visible").within(() => {
            cy.contains(/11-June-2030\s+22:00/).should("be.visible");
        });
    });

    it("uses configured long date format and localized month name for all-day event under de_DE", () => {
        setAppLocale("de_DE");
        cy.adminRequestLogin();
        cy.visit("event/calendars");
        cy.get("#calendar [data-date]", { timeout: 20000 }).should("exist");

        cy.window().then((win) => {
            win.CRM.systemConfigs.sDateFormatLong = "d. m Y";
            const calendar = win.CRM.fullcalendar;
            calendar.gotoDate("2030-06-15");
        });

        cy.contains(".fc-event", "Viewer All-Day Localized Event", { timeout: 15000 }).click();
        cy.get(".bootbox, .modal.show").should("be.visible").within(() => {
            cy.contains(/15\.\s+Juni\s+2030/).should("be.visible");
        });
    });
});
