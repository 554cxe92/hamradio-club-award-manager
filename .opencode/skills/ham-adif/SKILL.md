---
name: ham-adif
description: ADIF (Amateur Data Interchange Format) specification v3.1.7 for amateur radio QSO logging, including all standard fields, data types, enumerations, ADI/ADX file parsing, import/export, and Laravel database mapping
---

## What I do

- Parse and generate ADIF (ADI format) files for QSO import/export
- Map ADIF fields to Laravel database columns
- Validate ADIF data types, enumerations, and field dependencies
- Handle user-defined fields and header records
- Convert between ADI (tag-based) and ADX (XML) formats

## ADIF file structure

### ADI format
```
Optional header text
<adif_ver:5>3.1.7
<programid:5>MyApp
<eoh>
<call:6>DL1ABC<band:3>20M<mode:3>SSB<qso_date:8>20240115<time_on:4>1423<rst_sent:2>59<rst_rcvd:2>59<eor>
<call:5>F5XYZ<band:3>40M<mode:2>CW<qso_date:8>20240115<time_on:4>1445<rst_sent:3>599<rst_rcvd:3>579<eor>
```

### Data specifier format
```
<FIELDNAME:LENGTH[:TYPE]>DATA
```
Field names are case-insensitive. Length is decimal character count. Type indicator is optional.

## Core QSO fields

### Identity and timing
| Field | Type | Description |
|-------|------|-------------|
| CALL | String | Contacted station callsign |
| OPERATOR | String | Logging operator callsign |
| STATION_CALLSIGN | String | Station callsign used (may differ from operator) |
| OWNER_CALLSIGN | String | Callsign of station owner |
| QSO_DATE | Date (YYYYMMDD) | QSO date |
| TIME_ON | Time (HHMM or HHMMSS) | QSO start time UTC |
| QSO_DATE_OFF | Date | QSO end date |
| TIME_OFF | Time | QSO end time UTC |
| QSO_COMPLETE | String | QSO completeness: Y, N, NIL, ? |
| QSO_RANDOM | Boolean | Y if QSO was random, not scheduled |

### Frequency and mode
| Field | Type | Description |
|-------|------|-------------|
| BAND | Enumeration | Band (160M, 80M, 60M, 40M, 30M, 20M, 17M, 15M, 12M, 10M, 6M, 4M, 2M, 70CM, 23CM, etc.) |
| BAND_RX | Enumeration | Receive band (for split/crossband) |
| FREQ | Number | TX frequency in MHz |
| FREQ_RX | Number | RX frequency in MHz |
| MODE | Enumeration | Mode (SSB, CW, FM, AM, RTTY, FT8, FT4, PSK, DSTAR, C4FM, etc.) |
| SUBMODE | Enumeration | Submode (USB, LSB, JS8, etc.) |

### Signal reports
| Field | Type | Description |
|-------|------|-------------|
| RST_SENT | String | Signal report sent |
| RST_RCVD | String | Signal report received |
| SWL | Boolean | Y if SWL (shortwave listener) report |

### Location — contacted station
| Field | Type | Description |
|-------|------|-------------|
| GRIDSQUARE | GridSquare | Maidenhead grid (4/6/8 char) |
| GRIDSQUARE_EXT | GridSquareExt | Extended grid characters |
| LAT | Location | Latitude (XDDD MM.MMM) |
| LON | Location | Longitude (XDDD MM.MMM) |
| COUNTRY | String | DXCC entity name |
| DXCC | IntlString | DXCC entity number |
| CQZ | PositiveInteger | CQ zone (1-40) |
| ITUZ | PositiveInteger | ITU zone |
| CONT | Enumeration | Continent (NA, SA, EU, AF, AS, OC, AN) |
| STATE | Enumeration | Primary administrative subdivision |
| CNTY | Enumeration | Secondary admin subdivision (US county) |
| CNTY_ALT | String | Alternate county |
| IOTA | IOTARef | IOTA reference (e.g. EU-001) |
| SOTA_REF | SOTARef | SOTA summit reference |
| WWFF_REF | WWFFRef | WWFF park reference |
| POTA_REF | POTARef | POTA park reference |
| SIG | String | Special activity/event name |
| SIG_INFO | String | Special activity/event info |
| VUCC_GRIDS | GridSquareList | VUCC grids (comma-separated) |
| DARC_DOK | String | DARC DOK code |

### Location — my station
| Field | Type | Description |
|-------|------|-------------|
| MY_GRIDSQUARE | GridSquare | My Maidenhead grid |
| MY_GRIDSQUARE_EXT | GridSquareExt | My extended grid |
| MY_LAT | Location | My latitude |
| MY_LON | Location | My longitude |
| MY_COUNTRY | String | My DXCC entity name |
| MY_DXCC | IntlString | My DXCC entity number |
| MY_CQ_ZONE | PositiveInteger | My CQ zone |
| MY_ITU_ZONE | PositiveInteger | My ITU zone |
| MY_STATE | Enumeration | My state/province |
| MY_CNTY | Enumeration | My county |
| MY_CNTY_ALT | String | My alternate county |
| MY_IOTA | IOTARef | My IOTA reference |
| MY_SOTA_REF | SOTARef | My SOTA reference |
| MY_WWFF_REF | WWFFRef | My WWFF reference |
| MY_POTA_REF | POTARef | My POTA reference |
| MY_SIG | String | My special activity |
| MY_SIG_INFO | String | My special activity info |
| MY_VUCC_GRIDS | GridSquareList | My VUCC grids |
| MY_CITY | String | My city |
| MY_NAME | String | My name |
| MY_POSTAL_CODE | String | My postal code |
| MY_STREET | String | My street address |
| MY_ANTENNA | String | My antenna description |
| MY_RIG | String | My rig description |
| MY_DARC_DOK | String | My DARC DOK |

### Contest fields
| Field | Type | Description |
|-------|------|-------------|
| CONTEST_ID | String | Contest identifier (CQWW, CQWPX, ARRLDX, etc.) |
| SRX | Number | Received serial number |
| SRX_STRING | String | Received exchange string |
| STX | Number | Sent serial number |
| STX_STRING | String | Sent exchange string |
| CLASS | String | ARRL Field Day class |
| ARRL_SECT | Enumeration | ARRL section |
| CHECK | String | Sweepstakes check |
| PRECEDENCE | String | Sweepstakes precedence |

### QSL fields
| Field | Type | Description |
|-------|------|-------------|
| QSL_SENT | Enumeration | QSL sent status: Y, N, R, I, Q |
| QSL_SENT_VIA | Enumeration | Via: B (bureau), D (direct), E (electronic), M (manager) |
| QSL_RCVD | Enumeration | QSL received status: Y, N, R, I, V |
| QSL_RCVD_VIA | Enumeration | Via: B, D, E, M |
| QSLRDATE | Date | QSL received date |
| QSLSDATE | Date | QSL sent date |
| QSL_VIA | String | QSL route/manager info |
| QSLMSG | String | QSL message sent |
| QSLMSG_RCVD | String | QSL message received |

### LoTW fields
| Field | Type | Description |
|-------|------|-------------|
| LOTW_QSL_SENT | Enumeration | LoTW sent: Y, N, R, I, Q |
| LOTW_QSLSDATE | Date | LoTW sent date |
| LOTW_QSL_RCVD | Enumeration | LoTW received: Y, N, R, I, V |
| LOTW_QSLRDATE | Date | LoTW received date |

### eQSL fields
| Field | Type | Description |
|-------|------|-------------|
| EQSL_QSL_SENT | Enumeration | eQSL sent: Y, N, R, I, Q |
| EQSL_QSLSDATE | Date | eQSL sent date |
| EQSL_QSL_RCVD | Enumeration | eQSL received: Y, N, R, I, V |
| EQSL_QSLRDATE | Date | eQSL received date |

### DCL (QRZ.com) fields
| Field | Type | Description |
|-------|------|-------------|
| DCL_QSL_SENT | Enumeration | DCL sent status |
| DCL_QSLSDATE | Date | DCL sent date |
| DCL_QSL_RCVD | Enumeration | DCL received status |
| DCL_QSLRDATE | Date | DCL received date |

### Award and credit
| Field | Type | Description |
|-------|------|-------------|
| AWARD_SUBMITTED | SponsoredAwardList | Awards submitted |
| AWARD_GRANTED | SponsoredAwardList | Awards granted |
| CREDIT_SUBMITTED | CreditList | Credits submitted |
| CREDIT_GRANTED | CreditList | Credits granted |

### Propagation
| Field | Type | Description |
|-------|------|-------------|
| PROP_MODE | Enumeration | Propagation mode (SAT, TR, ES, MS, AUR, EME, IoS, etc.) |
| SAT_NAME | String | Satellite name |
| SAT_MODE | String | Satellite mode (e.g. U/V) |
| ANT_AZ | Number | Antenna azimuth (0-360) |
| ANT_EL | Number | Antenna elevation (-90 to 90) |
| A_INDEX | Number | A index |
| K_INDEX | Number | K index |
| SFI | Number | Solar flux index |
| DISTANCE | Number | Contact distance in km |
| MAX_BURSTS | Number | Max meteor scatter bursts |
| NR_BURSTS | Number | Number of bursts heard |
| NR_PINGS | Number | Number of pings heard |
| MS_SHOWER | String | Meteor shower name |
| FORCE_INIT | Boolean | Force init (satellite) |

### Equipment
| Field | Type | Description |
|-------|------|-------------|
| RIG | String | Rig description |
| MY_RIG | String | My rig |
| ANT_PATH | Enumeration | Antenna path (G, O, S, L) |
| TX_PWR | Number | Transmit power in watts |
| RX_PWR | Number | Receive power in watts |
| MY_ANTENNA | String | My antenna |
| MORSE_KEY_INFO | String | Morse key info |
| MORSE_KEY_TYPE | Enumeration | Morse key type |
| MY_MORSE_KEY_INFO | String | My morse key info |
| MY_MORSE_KEY_TYPE | Enumeration | My morse key type |

### Contacted station info
| Field | Type | Description |
|-------|------|-------------|
| NAME | String | Contacted operator name |
| AGE | Number | Contacted operator age |
| EMAIL | String | Email address |
| WEB | String | Web URL |
| ADDRESS | IntlMultilineString | Mailing address |
| NOTES | IntlMultilineString | Notes |
| COMMENT | IntlMultilineString | QSO comment |
| PUBLIC_KEY | String | Public encryption key |

### Misc
| Field | Type | Description |
|-------|------|-------------|
| APP_*_* | varies | Application-defined fields (APP_MYAPP_FIELDNAME) |
| FISTS | PositiveInteger | FISTS member number |
| FISTS_CC | PositiveInteger | FISTS Century Certificate number |
| USACA_COUNTIES | String | Two US counties for boundary QSO |
| TEN_TEN | PositiveInteger | Ten-Ten member number |
| UKSMG | PositiveInteger | UKSMG member number |
| HAMLOGEU_QSO_UPLOAD_DATE | Date | HamlogEU upload date |
| HAMLOGEU_QSO_UPLOAD_STATUS | Enumeration | HamlogEU upload status |
| HAMQTH_QSO_UPLOAD_DATE | Date | HamQTH upload date |
| HAMQTH_QSO_UPLOAD_STATUS | Enumeration | HamQTH upload status |
| HRDLOG_QSO_UPLOAD_DATE | Date | HRDLog upload date |
| HRDLOG_QSO_UPLOAD_STATUS | Enumeration | HRDLog upload status |
| QRZCOM_QSO_DOWNLOAD_DATE | Date | QRZ.com download date |
| QRZCOM_QSO_DOWNLOAD_STATUS | Enumeration | QRZ.com download status |
| QRZCOM_QSO_UPLOAD_DATE | Date | QRZ.com upload date |
| QRZCOM_QSO_UPLOAD_STATUS | Enumeration | QRZ.com upload status |
| CLUBLOG_QSO_UPLOAD_DATE | Date | Club Log upload date |
| CLUBLOG_QSO_UPLOAD_STATUS | Enumeration | Club Log upload status |

## ADIF data types

| Type | Format | Example |
|------|--------|---------|
| Boolean | Y or N | Y |
| Date | YYYYMMDD | 20240115 |
| Time | HHMM or HHMMSS | 1423, 142300 |
| String | ASCII printable | DL1ABC |
| IntlString | UTF-8 | Müller |
| Number | decimal | 14.250000 |
| PositiveInteger | unsigned int | 14 |
| Location | XDDD MM.MMM | N047 22.500 |
| GridSquare | Maidenhead | JN47KM |
| IOTARef | CC-NNN | EU-001 |
| SOTARef | XX/YY-NNN | HB/BE-001 |

## Band enumeration values

160M, 80M, 60M, 40M, 30M, 20M, 17M, 15M, 12M, 10M, 6M, 4M, 2M, 1.25M, 70CM, 33CM, 23CM, 13CM, 9CM, 6CM, 3CM, 1.25CM, 6MM, 4MM, 2.5MM, 2MM, 1MM, submm

## Band frequency ranges (MHz)

| Band | Lower | Upper |
|------|-------|-------|
| 160M | 1.8 | 2.0 |
| 80M | 3.5 | 4.0 |
| 60M | 5.06 | 5.45 |
| 40M | 7.0 | 7.3 |
| 30M | 10.1 | 10.15 |
| 20M | 14.0 | 14.35 |
| 17M | 18.068 | 18.168 |
| 15M | 21.0 | 21.45 |
| 12M | 24.89 | 24.99 |
| 10M | 28.0 | 29.7 |
| 6M | 50.0 | 54.0 |
| 2M | 144.0 | 148.0 |
| 70CM | 420.0 | 450.0 |

## QSL status values

- **Y** — Yes (confirmed/sent)
- **N** — No
- **R** — Requested
- **I** — Ignore/invalid
- **Q** — Queued
- **V** — Verified (received only)

## PHP parsing pattern

```php
public function parseAdi(string $content): array
{
    // Strip header if present
    $headerEnd = stripos($content, '<eoh>');
    $data = $headerEnd !== false
        ? substr($content, $headerEnd + 5)
        : $content;

    $records = [];
    $current = [];

    preg_match_all(
        '/<([a-z_]+):(\d+)(?::([a-z]))?>(.*?)(?=<[a-z_]+:\d|<eor>)/is',
        $data,
        $matches,
        PREG_SET_ORDER
    );

    foreach ($matches as $match) {
        $field = strtoupper($match[1]);
        $length = (int) $match[2];
        $value = substr($match[4], 0, $length);
        $current[$field] = $value;
    }

    // Split on <eor>
    // ... handle record boundaries

    return $records;
}
```

## Field dependencies

- STATE depends on DXCC (export both together)
- CNTY depends on STATE and DXCC
- SUBMODE depends on MODE
- BAND_RX is only meaningful for split/crossband
- SAT_NAME and SAT_MODE only when PROP_MODE = SAT

