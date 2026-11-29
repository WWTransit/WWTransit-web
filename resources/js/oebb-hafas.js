import createOebbHafas from 'oebb-hafas';
import { enrichJourneyGeometry } from './oebb-journey-geometry.js';

const [operation, identifier, argument, dateTime] = process.argv.slice(2);
const timeout = setTimeout(() => {
    console.error(JSON.stringify({ error: 'ÖBB antwoordt niet binnen 25 seconden.' }));
    process.exit(1);
}, 25_000);

try {
    const hafas = createOebbHafas('WWTransit (+https://wwtransit.app)');
    const transformRequest = hafas.profile.transformReq;
    hafas.profile.transformReq = (context, request) => {
        const transformed = transformRequest(context, request);

        return context.opt.signal ? { ...transformed, signal: context.opt.signal } : transformed;
    };
    let result;

    if (operation === 'search') {
        if (!identifier || !/^\d{1,8}$/.test(identifier)) {
            throw new Error('Gebruik: search <ritnummer> [ISO-datumtijd met tijdzone].');
        }

        const when = argument ? new Date(argument) : new Date();

        if (Number.isNaN(when.getTime()) || (argument && !/(Z|[+-]\d{2}:\d{2})$/.test(argument))) {
            throw new Error('Geef een geldige ISO-datumtijd met tijdzone op.');
        }

        try {
            const trips = await hafas.tripsByName(identifier, {
                when,
                onlyCurrentlyRunning: false,
                products: {
                    nationalExpress: true,
                    national: true,
                    interregional: true,
                    regional: true,
                    suburban: true,
                    bus: false,
                    ferry: false,
                    subway: false,
                    tram: false,
                    onCall: false,
                },
            });

            result = {
                trips: trips.filter((trip) => Number(trip.line?.fahrtNr) === Number(identifier)),
            };
        } catch (error) {
            if (error.code !== 'NO_MATCH') {
                throw error;
            }

            result = { trips: [] };
        }
    } else if (operation === 'locations') {
        if (!identifier || [...identifier].length < 3 || [...identifier].length > 100) {
            throw new Error('Gebruik: locations <stationsnaam van 3 tot 100 tekens>.');
        }

        result = {
            locations: await hafas.locations(identifier, {
                results: 8, stops: true, addresses: false, poi: false,
            }),
        };
    } else if (operation === 'journeys') {
        if (!identifier || identifier.length > 100 || !argument || argument.length > 100 || identifier === argument) {
            throw new Error('Gebruik: journeys <vertrekstation-id> <aankomststation-id> [ISO-datumtijd].');
        }

        const departure = dateTime ? new Date(dateTime) : new Date();

        if (Number.isNaN(departure.getTime()) || (dateTime && !/(Z|[+-]\d{2}:\d{2})$/.test(dateTime))) {
            throw new Error('Geef een geldige ISO-datumtijd met tijdzone op.');
        }

        try {
            const response = await hafas.journeys(identifier, argument, { departure, results: 5, remarks: true });
            result = { journeys: response.journeys };
        } catch (error) {
            if (!['H890', 'H891'].includes(error.hafasErrorCode)) {
                throw error;
            }

            result = { journeys: [] };
        }
    } else if (operation === 'journey') {
        if (!identifier || identifier.length > 20000) {
            throw new Error('Gebruik: journey <refresh-token>.');
        }

        const journey = await hafas.refreshJourney(identifier, { stopovers: true, polylines: true, remarks: true });
        result = { journey: await enrichJourneyGeometry(hafas, journey) };
    } else if (operation === 'trip') {
        if (!identifier || identifier.length > 2048 || !argument || argument.length > 200) {
            throw new Error('Gebruik: trip <rit-id> <treinnaam uit zoekresultaat>.');
        }

        result = { trip: await hafas.trip(identifier, argument, { stopovers: true, remarks: true }) };
    } else {
        throw new Error('Kies search, trip, locations, journeys of journey als eerste argument.');
    }

    console.log(JSON.stringify(result));
} catch (error) {
    console.error(JSON.stringify({
        error: error.message || 'De ÖBB-aanvraag is mislukt.',
        code: error.code ?? null,
    }));
    process.exitCode = 1;
} finally {
    clearTimeout(timeout);
}
