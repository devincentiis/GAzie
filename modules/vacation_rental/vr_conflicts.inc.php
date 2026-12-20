<?php

if (!function_exists('vrNormalizeProviderKey')) {
    function vrNormalizeProviderKey($value) {
        $value = strtolower(trim((string)$value));

        if ($value === '') {
            return '';
        }

        $knownProviders = array(
            'booking' => 'booking',
            'airbnb' => 'airbnb',
            'expedia' => 'expedia',
            'vrbo' => 'vrbo',
            'homeaway' => 'vrbo',
            'agoda' => 'agoda',
            'tripadvisor' => 'tripadvisor'
        );

        foreach ($knownProviders as $needle => $key) {
            if (strpos($value, $needle) !== false) {
                return $key;
            }
        }

        return preg_replace('/[^a-z0-9]+/', '', $value);
    }
}


if (!function_exists('vrParseDateOnly')) {
    function vrParseDateOnly($value) {
        $value = trim((string)$value);

        if ($value === '') {
            return null;
        }

        $value = substr($value, 0, 10);

        // Formati ammessi: YYYY-MM-DD, DD-MM-YYYY, DD/MM/YYYY, YYYY/MM/DD.
        $formats = array(
            '!Y-m-d',
            '!d-m-Y',
            '!d/m/Y',
            '!Y/m/d'
        );

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $value);
            $errors = DateTime::getLastErrors();

            if (
                $date instanceof DateTime &&
                ($errors === false || (
                    intval($errors['warning_count']) === 0 &&
                    intval($errors['error_count']) === 0
                ))
            ) {
                return $date->format('Y-m-d');
            }
        }

        return false;
    }
	// ------------------------------------------------------------
	// DATE ANNUALI NEL FORMATO GG-MM
	// ------------------------------------------------------------

	function vrParseAnnualDate($value) {

		$value = trim((string)$value);

		if ($value === '') {
			return null;
		}

		// Accetto esclusivamente GG-MM
		if (!preg_match('/^(\d{2})-(\d{2})$/', $value, $m)) {
			return false;
		}

		$day = intval($m[1]);
		$month = intval($m[2]);

		if (!checkdate($month, $day, 2000)) {
			return false;
		}

		return array(
			'day' => $day,
			'month' => $month
		);
	}
	// ------------------------------------------------------------
	// CALCOLA LE DATE EFFETTIVE DEL PERIODO DI APERTURA ANNUALE
	// ------------------------------------------------------------

	function vrGetAnnualOpeningBounds($openFrom, $openTo, $eventStart) {

		$eventStart = substr(trim((string)$eventStart), 0, 10);

		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $eventStart, $m)) {
			return false;
		}

		$year = intval($m[1]);
		$month = intval($m[2]);
		$day = intval($m[3]);

		if (!checkdate($month, $day, $year)) {
			return false;
		}

		$fromYear = $year;
		$toYear = $year;

		if ($openFrom !== null && $openTo !== null) {

			$fromKey = $openFrom['month'] * 100 + $openFrom['day'];
			$toKey = $openTo['month'] * 100 + $openTo['day'];
			$eventKey = $month * 100 + $day;

			if ($fromKey > $toKey) {

				// Apertura e chiusura attraversano il cambio d'anno.
				if ($eventKey >= $fromKey) {
					$toYear = $year + 1;

				} elseif ($eventKey <= $toKey) {
					$fromYear = $year - 1;

				} else {
					// Siamo nel periodo di chiusura:
					// considero la prossima stagione.
					$toYear = $year + 1;
				}
			}
		}

		return array(
			'open_from' => ($openFrom !== null)
				? sprintf(
					'%04d-%02d-%02d',
					$fromYear,
					$openFrom['month'],
					$openFrom['day']
				)
				: null,

			'open_to' => ($openTo !== null)
				? sprintf(
					'%04d-%02d-%02d',
					$toYear,
					$openTo['month'],
					$openTo['day']
				)
				: null
		);
	}
}


if (!function_exists('vrGetOverlapInterval')) {
    function vrGetOverlapInterval($aStart, $aEnd, $bStart, $bEnd) {
        $start = ($aStart > $bStart) ? $aStart : $bStart;
        $end   = ($aEnd < $bEnd) ? $aEnd : $bEnd;

        if ($start >= $end) {
            return false;
        }

        return array(
            'start' => $start,
            'end' => $end
        );
    }
}


/**
 * Rileva le anomalie di occupazione del Vacation Rental.
 *
 * Esegue esclusivamente SELECT.
 * Non modifica il database e non invia email.
 *
 * $dateFrom e $dateTo sono facoltativi.
 * Se valorizzati, limitano la ricerca agli eventi che intersecano
 * l'intervallo [dateFrom, dateTo).
 *
 * Restituisce:
 *   array('conflicts' => [...], 'warnings' => [...])
 *
 * Restituisce false in caso di errore SQL o date richieste non valide.
 */
if (!function_exists('getIcalOverbookingConflicts')) {

    function getIcalOverbookingConflicts(
        $link,
        $azTables,
        $genTables,
        $dateFrom = null,
        $dateTo = null
    ) {

        if (!($link instanceof mysqli)) {
            return false;
        }

        // ------------------------------------------------------------
        // EVENTUALI LIMITI TEMPORALI
        // ------------------------------------------------------------

        $dateFromDb = date('Y-m-d');
		$dateToDb = null;

        if ($dateFrom !== null && trim((string)$dateFrom) !== '') {
            $dateFromDb = vrParseDateOnly($dateFrom);

            if ($dateFromDb === false) {
                return false;
            }
        }

        if ($dateTo !== null && trim((string)$dateTo) !== '') {
            $dateToDb = vrParseDateOnly($dateTo);

            if ($dateToDb === false) {
                return false;
            }
        }

        if (
            $dateFromDb !== null &&
            $dateToDb !== null &&
            $dateFromDb >= $dateToDb
        ) {
            return false;
        }

        $whereDate = '';

        if ($dateFromDb !== null) {
            $whereDate .= "
                AND re.end > '".
                mysqli_real_escape_string($link, $dateFromDb)."'";
        }

        if ($dateToDb !== null) {
            $whereDate .= "
                AND re.start < '".
                mysqli_real_escape_string($link, $dateToDb)."'";
        }


        // ------------------------------------------------------------
        // LETTURA EVENTI E DATI COLLEGATI
        // ------------------------------------------------------------

        $sql = "SELECT
                    re.id,
                    re.title,
                    re.start,
                    re.end,
                    re.house_code,
                    re.id_tesbro,
                    re.type,
                    re.Ical_sync_id,
                    re.ical_uid,

                    COALESCE(t.id_agente, 0) AS id_agente,
                    t.custom_field AS tes_custom_field,

                    COALESCE(ar.id_artico_group, 0) AS id_artico_group,

                    grp.descri AS facility_name,
                    grp.custom_field AS facility_custom_field,

                    ri.ical_descri AS ical_provider,

                    CONCAT_WS(' ', an.ragso1, an.ragso2)
                        AS booking_provider

                FROM ".$azTables."rental_events AS re

                LEFT JOIN ".$azTables."tesbro AS t
                    ON t.id_tes = re.id_tesbro

                LEFT JOIN ".$azTables."artico AS ar
                    ON ar.codice = re.house_code

                LEFT JOIN ".$azTables."artico_group AS grp
                    ON grp.id_artico_group = ar.id_artico_group

                LEFT JOIN ".$azTables."rental_ical AS ri
                    ON ri.id = re.Ical_sync_id

                LEFT JOIN ".$azTables."agenti AS agent
                    ON agent.id_agente = t.id_agente

                LEFT JOIN ".$azTables."clfoco AS cl
                    ON cl.codice = agent.id_fornitore

                LEFT JOIN ".$genTables."anagra AS an
                    ON an.id = cl.id_anagra

                WHERE re.type IN ('ALLOGGIO', 'ICal', 'PAUSA')
                  AND re.start < re.end
                  AND COALESCE(re.house_code, '') <> ''
                  ".$whereDate."

                ORDER BY re.house_code, re.start, re.end, re.id";

        $res = mysqli_query($link, $sql);

        if (!$res) {
            return false;
        }


        // ------------------------------------------------------------
        // ORGANIZZO GLI EVENTI PER ALLOGGIO
        // ------------------------------------------------------------

        $perHouse = array();
        $facilityPeriods = array();

        $warnings = array();
        $warningKeys = array();

        while ($row = mysqli_fetch_assoc($res)) {

            $type = strtoupper(trim((string)$row['type']));
            $idTesbro = intval($row['id_tesbro']);

            $status = '';

            $tesCustom = json_decode(
                (string)$row['tes_custom_field'],
                true
            );

            if (
                is_array($tesCustom) &&
                isset($tesCustom['vacation_rental']) &&
                is_array($tesCustom['vacation_rental']) &&
                isset($tesCustom['vacation_rental']['status'])
            ) {
                $status = strtoupper(
                    trim((string)$tesCustom['vacation_rental']['status'])
                );
            }

            // Prenotazioni annullate e relative PAUSA non sono attive.
            if ($status === 'CANCELLED') {
                continue;
            }

            // ALLOGGIO deve essere collegato a una testata.
            if ($type === 'ALLOGGIO' && $idTesbro <= 0) {
                continue;
            }

            // Considero solo gli iCal autonomi con UID.
            // Escludo:
            // - iCal già agganciati a una prenotazione;
            // - vecchi eventi senza UID;
            // - righe prive di Ical_sync_id.
            if ($type === 'ICAL') {

                if (
                    $idTesbro > 0 ||
                    intval($row['Ical_sync_id']) <= 0 ||
                    trim((string)$row['ical_uid']) === ''
                ) {
                    continue;
                }
            }

            $houseCode = trim((string)$row['house_code']);

            $row['start'] = substr((string)$row['start'], 0, 10);
            $row['end'] = substr((string)$row['end'], 0, 10);
            $row['id_tesbro'] = $idTesbro;
			$today = date('Y-m-d');

            // Per l'iCal uso la descrizione del feed.
            // Per ALLOGGIO e PAUSA uso l'agente della prenotazione.
            $row['provider_name'] = ($type === 'ICAL')
                ? trim((string)$row['ical_provider'])
                : trim((string)$row['booking_provider']);

            $row['provider_key'] = vrNormalizeProviderKey(
                $row['provider_name']
            );

            if (!isset($perHouse[$houseCode])) {

                $perHouse[$houseCode] = array(
                    'bookings' => array(),
                    'icals' => array(),
                    'pauses' => array()
                );
            }

           if ($type === 'ALLOGGIO') {

				// Non segnalo soggiorni dal giorno del check-in.
				if ($row['start'] > $today) {
					$perHouse[$houseCode]['bookings'][] = $row;
				}

			} elseif ($type === 'ICAL') {

				// Stessa regola per le occupazioni provenienti dagli OTA.
				if ($row['start'] > $today) {
					$perHouse[$houseCode]['icals'][] = $row;
				}

			} elseif ($type === 'PAUSA') {

				// Le PAUSA rimangono disponibili per il controllo
				// delle prenotazioni future.
				$perHouse[$houseCode]['pauses'][] = $row;
			}


            // --------------------------------------------------------
            // LEGGO IL PERIODO DI APERTURA DELLA STRUTTURA
            // Una sola volta per ogni id_artico_group.
            // --------------------------------------------------------

            $groupId = intval($row['id_artico_group']);

            if ($groupId > 0 && !isset($facilityPeriods[$groupId])) {

                $groupCustom = json_decode(
                    (string)$row['facility_custom_field'],
                    true
                );

                $vrGroup = (
                    is_array($groupCustom) &&
                    isset($groupCustom['vacation_rental']) &&
                    is_array($groupCustom['vacation_rental'])
                )
                    ? $groupCustom['vacation_rental']
                    : array();

                $rawOpenFrom = trim(
                    (string)($vrGroup['open_from'] ?? '')
                );

                $rawOpenTo = trim(
                    (string)($vrGroup['open_to'] ?? '')
                );

                $openFrom = vrParseAnnualDate($rawOpenFrom);
				$openTo = vrParseAnnualDate($rawOpenTo);

				$invalid = (
					$openFrom === false ||
					$openTo === false
				);

                $facilityPeriods[$groupId] = array(
                    'open_from' => $openFrom,
                    'open_to' => $openTo,
                    'invalid' => $invalid,
                    'facility_name' => (string)$row['facility_name']
                );

                if ($invalid) {

                    $warningKey = 'opening-date-'.$groupId;

                    if (!isset($warningKeys[$warningKey])) {

                        $warningKeys[$warningKey] = true;

                        $warnings[] = array(
                            'code' => 'INVALID_FACILITY_OPENING_DATES',
                            'id_artico_group' => $groupId,
                            'facility_name' => (string)$row['facility_name'],
                            'open_from' => $rawOpenFrom,
                            'open_to' => $rawOpenTo,
                            'message' =>
                                'Date open_from/open_to non valide o incoerenti nel JSON della struttura.'
                        );
                    }
                }
            }
        }

        mysqli_free_result($res);


        // ------------------------------------------------------------
        // ANALISI DEI CONFLITTI
        // ------------------------------------------------------------

        $conflicts = array();
        $seen = array();

        foreach ($perHouse as $houseCode => $sets) {

            $bookings = $sets['bookings'];
            $icals = $sets['icals'];
            $pauses = $sets['pauses'];


            // ========================================================
            // 1) DUE PRENOTAZIONI ALLOGGIO SOVRAPPOSTE
            // ========================================================

            $bookingCount = count($bookings);

            for ($i = 0; $i < $bookingCount; $i++) {

                for ($j = $i + 1; $j < $bookingCount; $j++) {

                    $a = $bookings[$i];
                    $b = $bookings[$j];

                    if (
                        intval($a['id_tesbro']) ===
                        intval($b['id_tesbro'])
                    ) {
                        continue;
                    }

                    $overlap = vrGetOverlapInterval(
                        $a['start'],
                        $a['end'],
                        $b['start'],
                        $b['end']
                    );

                    if ($overlap === false) {
                        continue;
                    }

                    $key = 'booking-booking-'.
                        min(intval($a['id']), intval($b['id'])).
                        '-'.
                        max(intval($a['id']), intval($b['id']));

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;

                    $conflicts[] = array(
                        'code' => 'BOOKING_OVERLAP',
                        'label' => 'Sovrapposizione tra prenotazioni',
                        'house_code' => $houseCode,
                        'start' => $overlap['start'],
                        'end' => $overlap['end'],

                        'booking_a' => array(
                            'rental_event_id' => intval($a['id']),
                            'id_tesbro' => intval($a['id_tesbro']),
                            'title' => (string)$a['title'],
                            'provider' => (string)$a['provider_name']
                        ),

                        'booking_b' => array(
                            'rental_event_id' => intval($b['id']),
                            'id_tesbro' => intval($b['id_tesbro']),
                            'title' => (string)$b['title'],
                            'provider' => (string)$b['provider_name']
                        )
                    );
                }
            }


            // ========================================================
            // 2) PRENOTAZIONE ALLOGGIO CONTRO EVENTO ICAL AUTONOMO
            // ========================================================

            foreach ($icals as $ical) {

                foreach ($bookings as $booking) {

                    $overlap = vrGetOverlapInterval(
                        $ical['start'],
                        $ical['end'],
                        $booking['start'],
                        $booking['end']
                    );

                    if ($overlap === false) {
                        continue;
                    }

                    // Se provengono dallo stesso OTA, l'iCal potrebbe
                    // rappresentare un semplice blocco del medesimo canale.
                    // Non lo classifico come overbooking.
                    $sameProvider = (
                        $ical['provider_key'] !== '' &&
                        $booking['provider_key'] !== '' &&
                        $ical['provider_key'] === $booking['provider_key']
                    );

                    if ($sameProvider) {
                        continue;
                    }

                    $key = 'ical-booking-'.
                        intval($ical['id']).
                        '-'.
                        intval($booking['id']);

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;

                    $conflicts[] = array(
                        'code' => 'ICAL_OVERBOOKING',
                        'label' => 'Possibile overbooking tra canali',
                        'house_code' => $houseCode,
                        'start' => $overlap['start'],
                        'end' => $overlap['end'],

                        'booking' => array(
                            'rental_event_id' => intval($booking['id']),
                            'id_tesbro' => intval($booking['id_tesbro']),
                            'title' => (string)$booking['title'],
                            'provider' => (string)$booking['provider_name']
                        ),

                        'ical' => array(
                            'rental_event_id' => intval($ical['id']),
                            'title' => (string)$ical['title'],
                            'provider' => (string)$ical['provider_name'],
                            'ical_uid' => (string)$ical['ical_uid'],
                            'Ical_sync_id' => intval($ical['Ical_sync_id'])
                        )
                    );
                }
				// ========================================================
				// 4B) EVENTO ICAL FUORI DAL PERIODO DI APERTURA STRUTTURA
				// ========================================================

				foreach ($icals as $ical) {

					$groupId = intval($ical['id_artico_group']);

					if (
						$groupId <= 0 ||
						!isset($facilityPeriods[$groupId])
					) {
						continue;
					}

					$period = $facilityPeriods[$groupId];

					if ($period['invalid']) {
						continue;
					}
					
					$openingBounds = vrGetAnnualOpeningBounds(
						$period['open_from'],
						$period['open_to'],
						$ical['start']
					);

					if ($openingBounds === false) {
						continue;
					}

					$reasons = array();

					if (
						$openingBounds['open_from'] !== null &&
						$ical['start'] < $openingBounds['open_from']
					) {
						$reasons[] = 'inizia prima dell’apertura';
					}

					if (
						$openingBounds['open_to'] !== null &&
						$ical['end'] > $openingBounds['open_to']
					) {
						$reasons[] = 'termina oltre la chiusura';
					}

					if (count($reasons) === 0) {
						continue;
					}

					$key = 'ical-closed-'.intval($ical['id']);

					if (isset($seen[$key])) {
						continue;
					}

					$seen[$key] = true;

					$conflicts[] = array(
						'code' => 'ICAL_OUTSIDE_OPENING',
						'label' => 'Evento iCal fuori periodo di apertura',
						'house_code' => $houseCode,
						'id_artico_group' => $groupId,
						'facility_name' => (string)$period['facility_name'],
						'start' => $ical['start'],
						'end' => $ical['end'],
						'reason' => implode('; ', $reasons),

						'opening' => $openingBounds,

						'ical' => array(
							'rental_event_id' => intval($ical['id']),
							'title' => (string)$ical['title'],
							'provider' => (string)$ical['provider_name'],
							'ical_uid' => (string)$ical['ical_uid'],
							'Ical_sync_id' => intval($ical['Ical_sync_id'])
						)
					);
				}
            }


            // ========================================================
            // 3) PRENOTAZIONE O ICAL DURANTE UNA PAUSA
            // ========================================================

            foreach ($pauses as $pause) {

                // ----------------------------------------------------
                // 3A) ALLOGGIO CONTRO PAUSA
                // ----------------------------------------------------

                foreach ($bookings as $booking) {

                    // Una PAUSA non confligge con la prenotazione
                    // che l'ha generata.
                    if (
                        intval($pause['id_tesbro']) > 0 &&
                        intval($pause['id_tesbro']) ===
                        intval($booking['id_tesbro'])
                    ) {
                        continue;
                    }

                    $overlap = vrGetOverlapInterval(
                        $pause['start'],
                        $pause['end'],
                        $booking['start'],
                        $booking['end']
                    );

                    if ($overlap === false) {
                        continue;
                    }

                    $key = 'booking-pause-'.
                        intval($pause['id']).
                        '-'.
                        intval($booking['id']);

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;

                    $conflicts[] = array(
                        'code' => 'BOOKING_DURING_PAUSE',
                        'label' => 'Prenotazione durante una PAUSA',
                        'house_code' => $houseCode,
                        'start' => $overlap['start'],
                        'end' => $overlap['end'],

                        'booking' => array(
                            'rental_event_id' => intval($booking['id']),
                            'id_tesbro' => intval($booking['id_tesbro']),
                            'title' => (string)$booking['title'],
                            'provider' => (string)$booking['provider_name']
                        ),

                        'pause' => array(
                            'rental_event_id' => intval($pause['id']),
                            'id_tesbro' => intval($pause['id_tesbro']),
                            'title' => (string)$pause['title'],
                            'provider' => (string)$pause['provider_name']
                        )
                    );
                }


                // ----------------------------------------------------
                // 3B) ICAL AUTONOMO CONTRO PAUSA
                // ----------------------------------------------------

                foreach ($icals as $ical) {

                    $overlap = vrGetOverlapInterval(
                        $pause['start'],
                        $pause['end'],
                        $ical['start'],
                        $ical['end']
                    );

                    if ($overlap === false) {
                        continue;
                    }

                    $sameProvider = (
                        $ical['provider_key'] !== '' &&
                        $pause['provider_key'] !== '' &&
                        $ical['provider_key'] === $pause['provider_key']
                    );

                    if ($sameProvider) {
                        continue;
                    }

                    $key = 'ical-pause-'.
                        intval($ical['id']).
                        '-'.
                        intval($pause['id']);

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;

                    $conflicts[] = array(
                        'code' => 'ICAL_DURING_PAUSE',
                        'label' => 'Evento iCal durante una PAUSA',
                        'house_code' => $houseCode,
                        'start' => $overlap['start'],
                        'end' => $overlap['end'],

                        'ical' => array(
                            'rental_event_id' => intval($ical['id']),
                            'title' => (string)$ical['title'],
                            'provider' => (string)$ical['provider_name'],
                            'ical_uid' => (string)$ical['ical_uid'],
                            'Ical_sync_id' => intval($ical['Ical_sync_id'])
                        ),

                        'pause' => array(
                            'rental_event_id' => intval($pause['id']),
                            'id_tesbro' => intval($pause['id_tesbro']),
                            'title' => (string)$pause['title'],
                            'provider' => (string)$pause['provider_name']
                        )
                    );
                }
            }


            // ========================================================
            // 4) PRENOTAZIONE FUORI DAL PERIODO DI APERTURA STRUTTURA
            // ========================================================

            foreach ($bookings as $booking) {

                $groupId = intval($booking['id_artico_group']);

                if (
                    $groupId <= 0 ||
                    !isset($facilityPeriods[$groupId])
                ) {
                    continue;
                }

                $period = $facilityPeriods[$groupId];

                if ($period['invalid']) {
                    continue;
                }

                $openingBounds = vrGetAnnualOpeningBounds(
					$period['open_from'],
					$period['open_to'],
					$booking['start']
				);

				if ($openingBounds === false) {
					continue;
				}

				$reasons = array();

				if (
					$openingBounds['open_from'] !== null &&
					$booking['start'] < $openingBounds['open_from']
				) {
					$reasons[] = 'inizia prima dell’apertura';
				}

				// open_to è l'ultimo giorno utile per il check-out.
				if (
					$openingBounds['open_to'] !== null &&
					$booking['end'] > $openingBounds['open_to']
				) {
					$reasons[] = 'termina oltre la chiusura';
				}

                if (count($reasons) === 0) {
                    continue;
                }

                $key = 'booking-closed-'.intval($booking['id']);

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;

                $conflicts[] = array(
                    'code' => 'BOOKING_OUTSIDE_OPENING',
                    'label' => 'Prenotazione fuori periodo di apertura',
                    'house_code' => $houseCode,
                    'id_artico_group' => $groupId,
                    'facility_name' => (string)$period['facility_name'],
                    'start' => $booking['start'],
                    'end' => $booking['end'],
                    'reason' => implode('; ', $reasons),

                    'opening' => $openingBounds,

                    'booking' => array(
                        'rental_event_id' => intval($booking['id']),
                        'id_tesbro' => intval($booking['id_tesbro']),
                        'title' => (string)$booking['title'],
                        'provider' => (string)$booking['provider_name']
                    )
                );
            }
        }


        // Ordino cronologicamente le anomalie.
        usort($conflicts, function ($a, $b) {

            $cmp = strcmp(
                (string)$a['start'],
                (string)$b['start']
            );

            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(
                (string)$a['code'],
                (string)$b['code']
            );
        });


        return array(
            'conflicts' => $conflicts,
            'warnings' => $warnings
        );
    }
}
