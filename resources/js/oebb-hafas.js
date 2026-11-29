import createOebbHafas from 'oebb-hafas';

const [operation, identifier, argument] = process.argv.slice(2);
const timeout = setTimeout(() => {
    console.error(JSON.stringify({ error: 'ÖBB antwoordt niet binnen 25 seconden.' }));
    process.exit(1);
}, 25_000);

try {
    const hafas = createOebbHafas('WWTransit (+https://wwtransit.app)');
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
    } else if (operation === 'trip') {
        if (!identifier || identifier.length > 2048 || !argument || argument.length > 200) {
            throw new Error('Gebruik: trip <rit-id> <treinnaam uit zoekresultaat>.');
        }

        result = { trip: await hafas.trip(identifier, argument, { stopovers: true, remarks: true }) };
    } else {
        throw new Error('Kies search of trip als eerste argument.');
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
