<?php

namespace App\Console\Commands;

use App\Helper;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\OrderAddress;
use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Services\Sales\WayfairService;
use LogicException;

class SyncOrdersWayfair extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:orders-wayfair {--limit=100} {--once=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从Wayfair同步并创建订单到至美通后台';

    // ["SCAC", "Name", "Ship Method"],
    private $carrierCodes = [
        ["UPSN", "UPS", "Parcel"],
        ["FDEG", "FedEx", "Parcel"],
        // ["USPS", "US Mail", "Parcel"],
        // ["DHLC", "DHL", "Parcel"],
        // ["AXPR", "Airborne Express", "Parcel"],
        // ["MAIL", "Canada Post", "Parcel"],
        // ["EXNS", "Express Transport", "Parcel"],
        // ["CTLK", "Citylink", "Parcel"],
        // ["BILS", "BILSI Logistics", "Parcel"],
        // ["PVSF", "PVS", "Parcel"],
        // ["EANC", "Dicom", "Parcel"],
        // ["LCST", "Low Cost Carrier", "Parcel"],
        ["OTHR", "Freight", "Freight"],
        ["ABFS", "ABF Trucking", "Freight"],
        ["WWAT", "Watkins Trucking", "Freight"],
        ["BSWS", "Bestway Shipping - Minesotta", "Freight"],
        ["CPYL", "Central Transport", "Freight"],
        ["ODFL", "Old Dominion", "Freight"],
        ["DYLT", "Daylight Transport", "Freight"],
        ["PITD", "Pitt Ohio", "Freight"],
        ["UPGF", "UPS Freight", "Freight"],
        ["GODJ", "G.O.D.", "Freight"],
        ["EXLA", "Estes-Express", "Freight"],
        ["EWCF", "Emery LTL", "Freight"],
        ["RDFS", "RoadRunner Transportation Services", "Freight"],
        ["CNWY", "Conway Freight", "Freight"],
        ["FGMT", "Freightmasters", "Freight"],
        ["ALQF", "Allstates", "Freight"],
        ["AIIH", "AIT Freight Systems", "Freight"],
        ["AACT", "AAA Cooper", "Freight"],
        ["BNAF", "BAX", "Freight"],
        ["WARD", "Ward Trucking", "Freight"],
        ["DUGN", "USF Dugan", "Freight"],
        ["PJXI", "PJAX", "Freight"],
        ["CENF", "Central Freight", "Freight"],
        ["TOWE", "Towne Air Freight", "Freight"],
        ["PMLI", "Pace Motor Lines", "Freight"],
        ["AVRT", "Averitt Express", "Freight"],
        ["DAWI", "Dawes Transport", "Freight"],
        ["RLCA", "R&L Carriers", "Freight"],
        ["SEFL", "Southeastern Freight Lines", "Freight"],
        ["BLLF", "Bullet Freight", "Freight"],
        ["VITR", "Vitran Express / Central Transport", "Freight"],
        ["NRMA", "Normandim", "Freight"],
        ["PUBL", "Public Logistics", "Freight"],
        ["ALVN", "Alvan", "Freight"],
        ["AEWS", "American West", "Freight"],
        ["MLXP", "Milan Express ", "Freight"],
        ["PRLA", "Purolator Courier Ltd.", "Freight"],
        ["LAXV", "Land Air Express of New England", "Freight"],
        ["BVLC", "Home Direct USA/Bekins", "Freight"],
        ["TEAL", "Teals Express", "Freight"],
        ["SAIA", "Saia", "Freight"],
        ["LKVL", "Lakeville Motor Express", "Freight"],
        ["NPME", "New Penn", "Freight"],
        ["MTRG", "Motor Cargo (UPS Freight)", "Freight"],
        ["LETL", "Lewis Trucking", "Freight"],
        ["ASGY", "Associated Global Systems", "Freight"],
        ["FTHT", "Foothill Trucking", "Freight"],
        ["DPHE", "Dependable Highway Express", "Freight"],
        ["PA1F", "Pilot White Glove", "Freight"],
        ["TGXS", "Transgroup", "Freight"],
        ["GFXP", "GFE - Ground Freight Expeditors", "Freight"],
        ["OAKH", "Oak Harbor Freight", "Freight"],
        ["VSXP", "Vision Express", "Freight"],
        ["JPXS", "JP Express", "Freight"],
        ["EXEL", "Exel", "Freight"],
        ["XGSI", "Xpress Global", "Freight"],
        ["MIDW", "Midwest Motor Express", "Freight"],
        ["BTVP", "Best Overnite Express", "Freight"],
        ["BAIE", "Baileys Express", "Freight"],
        ["RXIC", "Ross Express", "Freight"],
        ["ICAO", "ICAT Logistics", "Freight"],
        ["SRAW", "Sierra West Express", "Freight"],
        ["GITC", "G.I. Trucking", "Freight"],
        ["PVLI", "Plycon", "Freight"],
        ["CSHA", "Freightco Logistics", "Freight"],
        ["KKWQ", "K.K.W. Trucking", "Freight"],
        ["FXHD", "Furnigistix", "Freight"],
        ["MTVL", "Mountain Valley Transport", "Freight"],
        ["SPCG", "Specialized Transportation Inc (STI)", "Freight"],
        ["DTST", "DATS Trucking", "Freight"],
        ["HOSD", "HOSD Special Delivery", "Freight"],
        ["CON", "The Connection", "Freight"],
        ["CJCT", "Chapin Logistics", "Freight"],
        ["MFSY", "Manna Freight Systems", "Freight"],
        ["SERTA", "Serta White Glove", "Freight"],
        ["CFT", "Contract Furniture Transport", "Freight"],
        ["TOTL", "Total Transportation", "Freight"],
        ["MRNO", "Omni Transport", "Freight"],
        ["KYTT", "Key Trucking", "Freight"],
        ["PRTL", "Price Truck Line", "Freight"],
        ["TOTF", "Todd Transit", "Freight"],
        ["NTRC", "Nebraska Transport Company", "Freight"],
        ["PDS", "Publishers Distribution Services", "Freight"],
        ["HIS", "H.I.S. Freight", "Freight"],
        ["TRTR", "Three Rivers Trucking", "Freight"],
        ["ALSA", "All Star Trucking", "Freight"],
        ["GWX", "GW Express", "Freight"],
        ["DLVD", "Deliveries By Derek", "Freight"],
        ["VCTR", "V & C Trucking", "Freight"],
        ["NOPK", "North Park Transportation", "Freight"],
        ["CTWD", "City Wide Delivery", "Freight"],
        ["GLDF", "Gold Coast FreightWays", "Freight"],
        ["ROHT", "Rohman Truck", "Freight"],
        ["DHPW", "Wisconsin Nationwide", "Freight"],
        ["BKCO", "Truck FreightBus", "Freight"],
        ["DAFG", "Dayton Freight", "Freight"],
        ["CDSX", "Chad's Delivery Service", "Freight"],
        ["AMAP", "AMA Transportation", "Freight"],
        ["VALC", "Valley Cartage", "Freight"],
        ["PREX", "Priority Dispatch", "Freight"],
        ["W123", "Will Call - Customer Pickup", "Freight"],
        ["SNWS", "Soniq Transportation", "Freight"],
        ["BELC", "Belco Express Inc.", "Freight"],
        ["SATR", "SA Trucking", "Freight"],
        ["HOUT", "Houston Truck", "Freight"],
        ["TBIN", "Tampa Bay Office Movers", "Freight"],
        ["OVLD", "TST Overland Express", "Freight"],
        ["DFRI", "Dura Freight", "Freight"],
        ["KNTT", "Knutson Trucking", "Freight"],
        ["RBTW", "C. H. Robinson", "Freight"],
        ["POLN", "Pollon", "Freight"],
        ["EUSA", "Ceva Logistics", "Freight"],
        ["AWTR", "A & W Trucking", "Freight"],
        ["RYLO", "Royal Transportation", "Freight"],
        ["WTLN", "Winter Truck Line", "Freight"],
        ["TAXA", "Tax AirFreight", "Freight"],
        ["SWTL", "Southwestern Motor Transport", "Freight"],
        ["PYLE", "A. Duie Pyle", "Freight"],
        ["DAWS", "DAWES Freight", "Freight"],
        ["CTBV", "Custom Companies", "Freight"],
        ["TAND", "Tandom Logistics", "Freight"],
        ["CPUX", "Customer Pickup", "Freight"],
        ["TCBX", "Twin Cities Brainerd Express", "Freight"],
        ["PAAF", "Pilot Air", "Freight"],
        ["FMSV", "FM Services", "Freight"],
        ["STDF", "Standard Forwarding", "Freight"],
        ["CGOR", "Cargo Transporters", "Freight"],
        ["NEWL", "New Century", "Freight"],
        ["VPEX", "Volpe Express", "Freight"],
        ["PROO", "PRO Exress", "Freight"],
        ["CCYQ", "CrossCountry Freight Solutions", "Freight"],
        ["SVOO", "Service One Transportation", "Freight"],
        ["BSCN", "Boston Contracters", "Freight"],
        ["HEPD", "HEP Direct", "Freight"],
        ["MDGT", "Mcdonough Trucking", "Freight"],
        ["RPMT", "RPM Trucking Co.", "Freight"],
        ["BTNB", "Benton Express", "Freight"],
        ["SUND", "Sun Delivery", "Freight"],
        ["RHEX", "R.H. GIBBS Express", "Freight"],
        ["DHRN", "Dohrn Trucking", "Freight"],
        ["SEEX", "Security Express", "Freight"],
        ["CEOT", "C E O Trucking", "Freight"],
        ["UPUK", "UPS - UK", "Freight"],
        ["DHLU", "DHL UK (SP)", "Freight"],
        ["FXNL", "FedEx Freight", "Freight"],
        ["PFCE", "Parcelforce", "Freight"],
        ["CFWL", "Canadian Freightways", "Freight"],
        ["GOJI", "GOJIT", "Freight"],
        ["BYTP", "Byers", "Freight"],
        ["DAYR", "Day & Ross", "Freight"],
        ["SPDY", "Speedy", "Freight"],
        ["CTQH", "Champion Logistics Group ", "Freight"],
        ["DHDE", "DHL Paket DEU", "Freight"],
        ["RDWY", "YRC", "Freight"],
        ["LBI", "LBI Fleet", "Freight"],
        ["HRMS", "Hermes Einrichtungs Service", "Freight"],
        ["UPDE", "UPS - DEU", "Freight"],
        ["PMUK", "Pacemaker - UK", "Freight"],
        ["XDPE", "XDP", "Freight"],
        ["DPDE", "DPD DEU", "Freight"],
        ["GLDE", "GLS DEU", "Freight"],
        ["KLVL", "Kinetic Logistics", "Freight"],
        ["TNTK", "TNT UK", "Freight"],
        ["HMES", "USF Holland", "Freight"],
        ["RETL", "USF Reddaway", "Freight"],
        ["NEMF", "New England Motor Freight", "Freight"],
        ["WTVA", "Wilson Trucking", "Freight"],
        ["NWUK", "Network 4 - 2 man", "Freight"],
        ["DBSD", "DB Schenker DEU", "Freight"],
        ["KNDE", "Kuehne & Nagel DEU", "Freight"],
        ["VDSL", "VAST Delivery Solutions", "Freight"],
        ["SCNK", "DB Schenker", "Freight"],
        ["DFDE", "DHL Fr. DE (OLD)", "Freight"],
        ["NDLV", "NonstopDelivery, Inc.", "Freight"],
        ["NIDW", "DX Freight - 1 Man", "Freight"],
        ["MFRC", "Main Freight", "Freight"],
        ["UKML", "DHL Parcel UK", "Freight"],
        ["EFSI", "Exec Furn Services", "Freight"],
        ["JMAX", "J-MAX Transportation", "Freight"],
        ["KKWT", "World Wide Logistics/KKW", "Freight"],
        ["ONIT", "OTI Transportation", "Freight"],
        ["RCTS", "RCT Transportation", "Freight"],
        ["ZIPT", "Zip Express", "Freight"],
        ["VETK", "Van Eerden Trucking", "Freight"],
        ["UIDS", "TForce Logistics, LLC", "Freight"],
        ["PILO", "Pilot Freight Services", "Freight"],
        ["DHWG", "DHL Home Delivery GmbH", "Freight"],
        ["INDE", "Inntralog DEU - White Glove", "Freight"],
        ["DSEV", "DSE Services Inc", "Freight"],
        ["LHXL", "LH Express", "Freight"],
        ["PBLS", "PBLS, Inc.", "Freight"],
        ["HRSP", "Hermes World", "Freight"],
        ["TRUK", "Tramo - UK", "Freight"],
        ["OJCT", "OJC Trucking", "Freight"],
        ["GLUK", "GLS - UK", "Freight"],
        ["FSQL", "4 Square Logistics - UK", "Freight"],
        ["SDWW", "SameDay (Inactive)", "Freight"],
        ["UPUI", "UPS - UK Imports", "Freight"],
        ["CAXT", "Caxton Transport", "Freight"],
        ["DFSU", "DHL ES (SP)", "Freight"],
        ["SCNN", "Schneider National", "Freight"],
        ["LRGR", "Landstar", "Freight"],
        ["WENP", "Werner Enterprises", "Freight"],
        ["SWFT", "Swift Trucking", "Freight"],
        ["HDE1", "Hermes - Paket", "Freight"],
        ["DELG", "Demar Logistics", "Freight"],
        ["USIT", "UPS SCS-Container", "Freight"],
        ["DHLX", "DHL Express DE Int. (SP)", "Freight"],
        ["QDIN", "Quick Delivery Inc", "Freight"],
        ["IMEA", "Interstate Express", "Freight"],
        ["AVFE", "FastMile Logistics", "Freight"],
        ["TXGC", "Translogistix", "Freight"],
        ["BGHV", "THE BIG GUYS HOME DELIVERY INC", "Freight"],
        ["GBTI", "GLB AirgroupTrucking", "Freight"],
        ["CRHC", "Courier HCI", "Freight"],
        ["SNMQ", "S&M Moving Systems", "Freight"],
        ["FRVS", "Fallon M&S", "Freight"],
        ["DSVT", "DSV", "Freight"],
        ["SDVS", "San Diego Van & Storage", "Freight"],
        ["DRYN", "Daryl Flood Logistics", "Freight"],
        ["PRNL", "Purnell USA", "Freight"],
        ["PURS", "Pursuit Logistics", "Freight"],
        ["KWWC", "Kruse Worldwide", "Freight"],
        ["VCCO", "Veterans Distribution", "Freight"],
        ["MKOD", "Manko", "Freight"],
        ["CJCD", "Cory Companies", "Freight"],
        ["ETPE", "Extra Express", "Freight"],
        ["DIRA", "Diamond Reo Logistics", "Freight"],
        ["TGXL", "Tiger Logistics", "Freight"],
        ["DSVF", "DSV-1Man", "Freight"],
        ["ZEFL", "Zenith Freight Lines", "Freight"],
        ["SBFE", "SunBelt Furniture Xpress", "Freight"],
        ["JKTE", "J & K trucking", "Freight"],
        ["AGDY", "Hot Shot Logistics", "Freight"],
        ["CCRI", "Airport Courier Service", "Freight"],
        ["EDIY", "Empire Delivery, Inc", "Freight"],
        ["CCSJ", "Custom Courier Solutions", "Freight"],
        ["ATYM", "Atlantic Transport Systems", "Freight"],
        ["GCUS", "Groneck Courier Service", "Freight"],
        ["MACI", "Montana Air Cartage,Inc.", "Freight"],
        ["DDIS", "DASH", "Freight"],
        ["TBNS", "Tobin Transport, Inc.", "Freight"],
        ["DIDS", "Dimensions Delivers", "Freight"],
        ["MVPS", "Move Pros", "Freight"],
        ["RLDS", "Reliable Delivery", "Freight"],
        ["OTMD", "ONTIME EXPRESS DELIVERY, LLC", "Freight"],
        ["RTCB", "Right There Courier", "Freight"],
        ["QCSE", "Quick Courier Service", "Freight"],
        ["SUHT", "Supershot", "Freight"],
        ["PROM", "Panther", "Freight"],
        ["GSTC", "Goldstar Logistics", "Freight"],
        ["WWMF", "Wiseway Transportation", "Freight"],
        ["HJBT", "JB Hunt", "Freight"],
        ["JPXP", "JP Transport", "Freight"],
        ["FCUC", "Fleetstreet Couriers & Cargo", "Freight"],
        ["SWDS", "Statewide Transport, Inc.", "Freight"],
        ["NEXD", "Northeast Express Transportation", "Freight"],
        ["ACUE", "ACCESS COURIER", "Freight"],
        ["IDEF", "Island Deliveries", "Freight"],
        ["ALFM", "Alpha Logistics", "Freight"],
        ["ADVT", "Advanced Transfer", "Freight"],
        ["AALI", "ASA Logistics", "Freight"],
        ["DAMQ", "D.A.M. EXPRESS LLC", "Freight"],
        ["MMDS", "Mountain Men Delivery", "Freight"],
        ["ZPDY", "Zipp Delivery", "Freight"],
        ["GSIA", "SGI Delivery Solutions", "Freight"],
        ["DFRY", "Northwest Freight and Parcel (Diamond Freight)", "Freight"],
        ["CEAC", "Dixie  Moving & Storage", "Freight"],
        ["NEHD", "NEHDS", "Freight"],
        ["RCLH", "Racer Cartage & Logistics", "Freight"],
        ["SXLT", "Select Express", "Freight"],
        ["EGIC", "Esher Global", "Freight"],
        ["JCWS", "Johnston's Cartage", "Freight"],
        ["OF01", "OF SERVICE TRANSPORTATION", "Freight"],
        ["FLLV", "Federal Moving", "Freight"],
        ["CSEH", "CS Logistics", "Freight"],
        ["OFTA", "Of Transportation", "Freight"],
        ["UCLG", "Timeline Logistics - Houston", "Freight"],
        ["CLLQ", "Coyote Logistics", "Freight"],
        ["SDYD", "Spirit Delivery", "Freight"],
        ["KSMO", "Kings Moving and Storage", "Freight"],
        ["HSDB", "HotShot Deliveries Inc", "Freight"],
        ["MMAS", "Mesa Moving & Storage, GJ LLC", "Freight"],
        ["PRMS", "Premier Transfer and Storage", "Freight"],
        ["OSEH", "Off Shore Express Home Delivery", "Freight"],
        ["RHDY", "Reeds Home Delivery", "Freight"],
        ["ADYW", "Aptus Delivery Systems", "Freight"],
        ["WAYF", "Wayfair Delivery Network", "Freight"],
        ["OTGD", "On The Go Deliveries, Inc", "Freight"],
        ["SDVE", "Same Day Delivery - US", "Freight"],
        ["SPAK", "Speedy Pak", "Freight"],
        ["HLDS", "Hotline Delivery Systems", "Freight"],
        ["JTKG", "Jantt Trucking", "Freight"],
        ["MNDQ", "Zenith Express Delivery", "Freight"],
        ["CDCF", "C & D Couriers, Inc.", "Freight"],
        ["HMSI", "Hawkeye Moving Services, Inc.", "Freight"],
        ["HTHN", "Hi-Tech Transportation", "Freight"],
        ["PEIF", "Priority Same Day", "Freight"],
        ["AAMV", "All About Moving - GF", "Freight"],
        ["CQUE", "Crosstown", "Freight"],
        ["AMJ1", "AMJ Campbell Van Lines", "Freight"],
        ["PRPA", "Pro Relo Inc", "Freight"],
        ["TWMC", "Alero Worldwide Relocation and Distribution", "Freight"],
        ["ARWC", "Arrow Moving and Storage", "Freight"],
        ["STYH", "Styline Logistics", "Freight"],
        ["ATFO", "Ace Commercial Logistics", "Freight"],
        ["CORC", "Corpus Christi Transfer", "Freight"],
        ["LYKC", "Lykes Cartage", "Freight"],
        ["FCMV", "1st Class Moving  Storage", "Freight"],
        ["ILJ1", "iLog, LLC - PEN", "Freight"],
        ["AVMT", "Varco Moving and Storage", "Freight"],
        ["WKSH", "Watkins Shepard", "Freight"],
        ["DPES", "Tuya Logistics San Antonio", "Freight"],
        ["DECS", "Dash Express, LLC", "Freight"],
        ["ACNP", "Action Xpress", "Freight"],
        ["GLSD", "Guardian Logistics Solutions", "Freight"],
        ["EMSY", "On Trac", "Freight"],
        ["THTV", "Reno Tahoe Moving and Delivery", "Freight"],
        ["STDG", "Shannon Trucking and Storage", "Freight"],
        ["MLIH", "MacTrans Logistics", "Freight"],
        ["ZEHD", "Zenith Home Delivery", "Freight"],
        ["NFXR", "Northwest Furniture Xpress", "Freight"],
        ["UVLN", "Fresno Moving and Storage", "Freight"],
        ["AKDA", "A  K Delivery", "Freight"],
        ["AVCR", "Asheville Courier", "Freight"],
        ["XPMN", "Xpressman", "Freight"],
        ["MMEF", "Multi-Mode Logistics, LLC", "Freight"],
        ["VVNS", "Vandenberg Van & Storage", "Freight"],
        ["NEXY", "Monarch Storage", "Freight"],
        ["RDLW", "Rightaway Delivery LLC", "Freight"],
        ["AAIC", "Arrow Air Inc.", "Freight"],
        ["BMVQ", "Brendamour Moving & Storage, Inc.", "Freight"],
        ["ANOO", "American Courier", "Freight"],
        ["NWTS", "Brouwer Relocation", "Freight"],
        ["ARHG", "Action Cargo", "Freight"],
        ["TSP1", "TSP Delivery", "Freight"],
        ["DCSR", "Dachser", "Freight"],
        ["AWWL", "Accela", "Freight"],
        ["CRXV", "Courier Express", "Freight"],
        ["CPCS", "Cooper Courier CB ENTERPRISE LLC DBA", "Freight"],
        ["AAMG", "All About Moving - DL", "Freight"],
        ["BDSF", "Bestway Delivery Services, Inc.", "Freight"],
        ["ADUP", "All Canadian Courier Corp", "Freight"],
        ["VMSM", "Vanguard Moving Services", "Freight"],
        ["CSGQ", "Commercial Delivery Systems", "Freight"],
        ["ZDSW", "Waypoint Logistics", "Freight"],
        ["NERE", "New England Retail Express", "Freight"],
        ["DEJO", "DeJong Enterprises", "Freight"],
        ["DYXE", "Dynamex", "Freight"],
        ["CPCG", "Cape Cargo", "Freight"],
        ["DHUK", "DHL Paket UK", "Freight"],
        ["IDL1", "Ideal Logistics Corporation", "Freight"],
        ["BJSH", "BJS Distribution", "Freight"],
        ["CCYE", "Crescent City Delivery", "Freight"],
        ["ASP1", "ASAP Executive Courier Service", "Freight"],
        ["RECO", "Relais Colis", "Freight"],
        ["DPEA", "Tuya Logistics Austin", "Freight"],
        ["TOME", "Triple O Movers", "Freight"],
        ["EXP1", "ExpressWay Courier & Logistics", "Freight"],
        ["AAFR", "Action Freight Services", "Freight"],
        ["ROW1", "Rowley & Sons", "Freight"],
        ["POIT", "Point Roberts Auto Freight", "Freight"],
        ["FETS", "Fettes Transportation Systems", "Freight"],
        ["EST1", "Eastway Transportation", "Freight"],
        ["HFMD", "Hazen Transport", "Freight"],
        ["PFET", "Proficient Transportation", "Freight"],
        ["WWM1", "Windy West Movers", "Freight"],
        ["MTWT", "Mountain West Moving and Storage", "Freight"],
        ["UCL2", "Timeline Logistics - Dallas", "Freight"],
        ["CXIB", "Combined Express", "Freight"],
        ["SDCR", "Sameday Worldwide", "Freight"],
        ["UCFN", "United California Freight Solutions", "Freight"],
        ["SMD1", "Show Me Home Delivery - STL", "Freight"],
        ["PDX1", "PDX Movers", "Freight"],
        ["FDBF", "B.F. Fields Moving & Storage", "Freight"],
        ["OSAC", "Omega Solutions Transport Inc", "Freight"],
        ["SWMW", "Stewart Moving", "Freight"],
        ["BVX1", "Beavex - MIL", "Freight"],
        ["ESQC", "Esquire Logistics", "Freight"],
        ["HND1", "Henderson Transfer & Storage, Inc", "Freight"],
        ["DO NOT U", "DO NOT USE", "Freight"],
        ["ARR1", "Arrow XL", "Freight"],
        ["RVSS", "Redman Van & Storage", "Freight"],
        ["CANU", "Canadian Maritime", "Freight"],
        ["UCFS", "United California Freight Solutions (Linehaul)", "Freight"],
        ["CBC1", "CBC Moving", "Freight"],
        ["HAFL", "MAF Expedited", "Freight"],
        ["BLT1", "Brilliant Move, LLC", "Freight"],
        ["BKD1", "Black Diamond Moving", "Freight"],
        ["NBL1", "Diligent Delivery Systems", "Freight"],
        ["BTSO", "Bend Storage & Transfer", "Freight"],
        ["FEXO", "Falcon Express Transportation", "Freight"],
        ["QCK1", "Quick Time Logistics", "Freight"],
        ["MOGV", "Morgan Moving & Storage", "Freight"],
        ["UPSC", "UPS SCS- Canada Linehaul", "Freight"],
        ["RRRO", "Rainbow Movers", "Freight"],
        ["YODL", "Yodel - Tesco Click & Collect", "Freight"],
        ["RAFH", "Retriever Freight Services", "Freight"],
        ["BFSO", "Bergeron Freight Services", "Freight"],
        ["TXMC", "Cavalier Courier Logistics", "Freight"],
        ["RGDY", "RG Delivery", "Freight"],
        ["ILLJ", "iLog, LLC - TAL", "Freight"],
        ["REV1", "Revolution Delivery, Inc.", "Freight"],
        ["WGLS", "Western Logistics", "Freight"],
        ["USCO", "United States Cargo and Courier Service LLC", "Freight"],
        ["JKLH", "Jan Krediet_LineHaul [FN]", "Freight"],
        ["MFRM", "Mattress Firm", "Freight"],
        ["POF1", "Priority One Air Freight", "Freight"],
        ["GGT1", "Go Getters Trucking", "Freight"],
        ["CWAS", "Cowan Systems", "Freight"],
        ["WSXI", "Western Express", "Freight"],
        ["CVGP", "CAG Logistics", "Freight"],
        ["BLU1", "Blue Streak Couriers - Vegas", "Freight"],
        ["CGLL", "Cagney Global - TOL", "Freight"],
        ["LMBQ", "Lambert Transfer Company", "Freight"],
        ["RAS1", "RAS Delivery Services - PIT", "Freight"],
        ["OVN1", "Overnight Office", "Freight"],
        ["GLBL", "Global Transport", "Freight"],
        ["MXDG", "MXD Group", "Freight"],
        ["RAS2", "RAS Delivery Services - ELK", "Freight"],
        ["ZZM1", "Zzzzz's Moving", "Freight"],
        ["SAW1", "Saw Enterprises Inc", "Freight"],
        ["MRS1", "Morse Moving", "Freight"],
        ["FLMI", "Fidelitone - MI", "Freight"],
        ["SQL1", "Superior Quality Logistics", "Freight"],
        ["SMY1", "Smiley Movers LLC", "Freight"],
        ["JWLO", "JW Logistics - Richmond", "Freight"],
        ["DPDD", "DPD", "Freight"],
        ["DSDE", "Data Rush Couriers", "Freight"],
        ["JUFO", "Justo Delivery", "Freight"],
        ["CALJ", "CalArk", "Freight"],
        ["ABT1", "A&B Rapid Trucking - Medford", "Freight"],
        ["PHS1", "PHS Delivery", "Freight"],
        ["JANK", "Jan Krediet [FN]", "Freight"],
        ["CGL2", "Cagney Global - Dallas", "Freight"],
        ["RPMF", "RPM Freight Systems", "Freight"],
        ["LGTL", "LGT Logistics [FN]", "Freight"],
        ["PDS1", "PDS Courier Freight Systems", "Freight"],
        ["MMFJ", "M&M Express Services", "Freight"],
        ["CGL3", "Cagney Global - LAX", "Freight"],
        ["BVX2", "Beavex - TUL", "Freight"],
        ["FLM2", "Fidelitone - VA", "Freight"],
        ["FLM3", "Fidelitone - PA", "Freight"],
        ["BESY", "Best Transportation", "Freight"],
        ["SAP1", "ASAP Movers", "Freight"],
        ["CTSF", "Coast Transfer and Storage", "Freight"],
        ["RCH1", "RTO Logistics", "Freight"],
        ["GEXW", "Global Expedited", "Freight"],
        ["DCSR", "Dachser DE", "Freight"],
        ["OTA1", "On Time Logistics - SPR", "Freight"],
        ["RHNS", "Rhenus Freight", "Freight"],
        ["ABNE", "Aberdeen Express", "Freight"],
        ["AGCE", "ACI Motor Freight", "Freight"],
        ["ACGQ", "American Cartage", "Freight"],
        ["ALUK", "All States Trucking", "Freight"],
        ["BAHF", "B & H Freight Line", "Freight"],
        ["BEAV", "Beaver Express", "Freight"],
        ["BBFG", "Benjamin Best Freight, Inc", "Freight"],
        ["CMFC", "C&M Forwarding", "Freight"],
        ["DOLR", "Cal-Cleve Limited", "Freight"],
        ["CJRQ", "Cheeseman, LLC", "Freight"],
        ["CLNI", "Clearlane Freight Systems", "Freight"],
        ["CRSN", "Cranston", "Freight"],
        ["CRHM", "CRH Transportation", "Freight"],
        ["DLDS", "Diamond Line Delivery System", "Freight"],
        ["DSOH", "Distribution Solutions of Ohio", "Freight"],
        ["DBDE", "Double D Express", "Freight"],
        ["DUBL", "Dugan Truckline, LLC", "Freight"],
        ["FTSC", "Fort Transportation", "Freight"],
        ["FKSP", "Franklin Specialty Transport, Inc", "Freight"],
        ["FPOT", "Freeport Transportation", "Freight"],
        ["FCSY", "Frontline Freight", "Freight"],
        ["HRCF", "Hercules Forwarding", "Freight"],
        ["HEST", "Hess Trucking", "Freight"],
        ["HLNF", "Hot-Line Freight Systems", "Freight"],
        ["JJKQ", "Jack Jones Trucking", "Freight"],
        ["LMEL", "LME, Inc", "Freight"],
        ["LTIE", "Lohse Transfer", "Freight"],
        ["MGUL", "Magnum", "Freight"],
        ["MUMH", "Minute Man Transport", "Freight"],
        ["MIEI", "Miracle Express", "Freight"],
        ["NMTF", "N&M Transfer", "Freight"],
        ["NDPR", "NACC Transportation", "Freight"],
        ["NUMK", "NuMark Transportation", "Freight"],
        ["PAKH", "Pacific Alaska Freightways", "Freight"],
        ["PENS", "Peninsula Trucklines", "Freight"],
        ["PFEG", "Performance Freight Systems", "Freight"],
        ["RACP", "RAC Transport", "Freight"],
        ["RTKL", "Reserve Trucklines", "Freight"],
        ["RMER", "Riseling Motor Express", "Freight"],
        ["ROSI", "RMX Freight Systems", "Freight"],
        ["RUDE", "Rude Transportation", "Freight"],
        ["EVCP", "Explore Airtrans Services", "Freight"],
        ["ABT2", "A&B Rapid Trucking - Eugene", "Freight"],
        ["GCMP", "Genwest Transportation", "Freight"],
        ["SHIF", "Shift Freight", "Freight"],
        ["SITS", "Sidney Transport", "Freight"],
        ["SPAJ", "Span Alaska Transportation", "Freight"],
        ["SUXP", "Superior Express", "Freight"],
        ["SVSE", "Supervan Express", "Freight"],
        ["SUON", "Sutton Transportation", "Freight"],
        ["SWEY", "Sweeney Transportation", "Freight"],
        ["TONI", "Tony's Express", "Freight"],
        ["UFWL", "Ultimate Freightways", "Freight"],
        ["USRD", "US Road Freight", "Freight"],
        ["UPPN", "US Special Delivery", "Freight"],
        ["VOLT", "Volunteer Express", "Freight"],
        ["WEBE", "West Bend Transit", "Freight"],
        ["WKES", "Wiker Services", "Freight"],
        ["AHDK", "AM Home Delivery", "Freight"],
        ["DLWS", "Wayfair Dedicated", "Freight"],
        ["MTC1", "Matco", "Freight"],
        ["LKWW", "LKW Walter Linehaul", "Freight"],
        ["DDBY", "DDC Logistics Inc.", "Freight"],
        ["REIM", "Reimer", "Freight"],
        ["BNLS", "BNSF LOGISTICS LLC", "Freight"],
        ["SYHI", "Supply Chain Solutions", "Freight"],
        ["CAL2", "CalArk - Springdale", "Freight"],
        ["DBUY", "Direct Buy", "Freight"],
        ["GOLO", "Go Logistics", "Freight"],
        ["KORE", "Kore Logistics - Calgary", "Freight"],
        ["CADD", "Cadden Moving", "Freight"],
        ["HUK1", "DONOTUSEHermes World", "Freight"],
        ["CSCD", "Cascadia Distribution", "Freight"],
        ["RABN", "Raben", "Freight"],
        ["NALP", "North American Logistics Group", "Freight"],
        ["PASC", "Paschall Truck Lines", "Freight"],
        ["WLF1", "Wolf Home Operations", "Freight"],
        ["XPOL", "XPO", "Freight"],
        ["ECHO", "Echo Global Logistics", "Freight"],
        ["EPES", "Epes Transport", "Freight"],
        ["SFPA", "Sunset Pacific Transportation", "Freight"],
        ["BOUF", "Bolus Freight", "Freight"],
        ["TTMS", "Total Transport of Mississippi", "Freight"],
        ["HHWY", "HUB Group", "Freight"],
        ["CVEN", "Covenant Transport Group", "Freight"],
        ["CRPS", "CRST", "Freight"],
        ["QKCS", "Quick Courier - HSB", "Freight"],
        ["MHCK", "Mohawk Global Logistics", "Freight"],
        ["MAEU", "Maersk", "Freight"],
        ["MATS", "Matson", "Freight"],
        ["OOLU", "OOCL", "Freight"],
        ["EGLV", "Evergreen", "Freight"],
        ["COSU", "Cosco", "Freight"],
        ["KKLU", "K-Line", "Freight"],
        ["MSCU", "MSC", "Freight"],
        ["HLCU", "Hapag-Lloyd", "Freight"],
        ["CMDU", "CMA CGM", "Freight"],
        ["NYKS", "NYK", "Freight"],
        ["UASU", "UASC Lines", "Freight"],
        ["ZIMU", "ZIM", "Freight"],
        ["MOLU", "MOL", "Freight"],
        ["SUDU", "Hamburg Sud", "Freight"],
        ["APLU", "APL", "Freight"],
        ["TTHY", "TSI Trucking", "Freight"],
        ["HDMU", "Hyundai Merchant Marine Co.", "Freight"],
        ["FGOD", "FGO", "Freight"],
        ["RSHD", "Rhenus Home Delivery", "Freight"],
        ["SNNL", "Watkins & Shepard Final Mile", "Freight"],
        ["WHLC", "Wan Hai Lines Ltd", "Freight"],
        ["LWRS", "Lawrence Companies", "Freight"],
        ["WATL", "Wayfair - McDonough", "Freight"],
        ["WCST", "Wayfair - Carol Stream", "Freight"],
        ["DED1", "Dedicated Logistics Services", "Freight"],
        ["DIFN", "DIF Trucking", "Freight"],
        ["TKSJ", "Transmedik", "Freight"],
        ["WLIN", "Wayfair - Linden", "Freight"],
        ["DHNL", "DHL NL", "Freight"],
        ["MMQP", "M&M Transport", "Freight"],
        ["DHNL", "DHL Paket NL", "Freight"],
        ["SSOA", "Supplier Own Account", "Freight"],
        ["SPK1", "Speedy Pak - COL", "Freight"],
        ["SPK2", "Speedy Pak - GRVL", "Freight"],
        ["SPK3", "Speedy Pak - MYRT", "Freight"],
        ["GSS1", "Granite State Shuttle Service", "Freight"],
        ["EDFF", "Evans Delivery Company", "Freight"],
        ["GOEX", "Go Express, LLC", "Freight"],
        ["CFEM", "Constant Force LLC", "Freight"],
        ["WIAH", "Wayfair - Houston - Langfield", "Freight"],
        ["WGSO", "Wayfair - Greensboro", "Freight"],
        ["WDFW", "Wayfair - Flower Mound", "Freight"],
        ["SMLM", "SM Lines", "Freight"],
        ["FMLP", "Fastmile - Linden Pickups", "Freight"],
        ["WBDC", "Wayfair - Jessup", "Freight"],
        ["TUFF", "Tuffnells Parcel Express", "Freight"],
        ["HJBI", "JB Hunt Intermodal", "Freight"],
        ["WSNL", "Wayfair - San Leandro", "Freight"],
        ["KSTY", "Kittle's Transportation, LLC", "Freight"],
        ["WDTW", "Wayfair - Livonia", "Freight"],
        ["TEHT", "Tech Trans", "Freight"],
        ["WCLE", "Wayfair - Strongsville", "Freight"],
        ["BDAC", "Phoenix Installation", "Freight"],
        ["FGOP", "FGO Pickups", "Freight"],
        ["WTPA", "Wayfair - Riverview", "Freight"],
        ["WDEN", "Wayfair - Aurora", "Freight"],
        ["WMCO", "Wayfair - Orlando", "Freight"],
        ["CEXQ", "Commercial Express, Inc.", "Freight"],
        ["JWL2", "JW Logistics - OKC", "Freight"],
        ["GELA", "GE Large Appliances", "Freight"],
        ["BFFV", "Buffalo Courier Services Inc.", "Freight"],
        ["OTA2", "On Time Logistics - LIT", "Freight"],
        ["SRS1", "Ship Right Solutions", "Freight"],
        ["WBOS", "Wayfair - Westborough", "Freight"],
        ["FG2P", "FGO Linden 2 person teams", "Freight"],
        ["FG3P", "FGO Linden 3 person teams", "Freight"],
        ["MNHD", "3MNH", "Freight"],
        ["OVDL", "Ovis-Diverse Logistics", "Freight"],
        ["KOR2", "Kore Logistics - Edmonton", "Freight"],
        ["CHRB", "C.H. Robinson - Europe", "Freight"],
        ["PKGE", "Package Express Inc", "Freight"],
        ["DMRG", "DM Transportation", "Freight"],
        ["DJRT", "DJR Trucking", "Freight"],
        ["CEVA", "CEVA Logistics", "Freight"],
        ["AMJ2", "AMJ Campbell - Toronto", "Freight"],
        ["AMJ3", "AMJ Campbell - Montreal", "Freight"],
        ["WMIA", "Wayfair - Pompano", "Freight"],
        ["GADL", "G&D Integrated", "Freight"],
        ["BRPJ", "Brown's Moving & Storage Co Inc", "Freight"],
        ["GLTN", "Performance Team", "Freight"],
        ["VMSQ", "Valley Moving & Storage", "Freight"],
        ["NCSP", "NAL - Carol Stream Pickups", "Freight"],
        ["WMCO", "Wayfair - Orlando", "Freight"],
        ["AMJ4", "AMJ Campbell - Regina", "Freight"],
        ["AMJ5", "AMJ Campbell - Saskatoon", "Freight"],
        ["AMJ6", "AMJ Campbell - Winnipeg", "Freight"],
        ["IEGJ", "Interstate Express Aurora Overnight Grand Junction", "Freight"],
        ["IEAD", "Interstate Express Aurora Overnight Durango", "Freight"],
        ["IEAT", "Interstate Express Aurora Overnight Trinidad", "Freight"],
        ["BBF1", "B2B Fedex Dummy", "Freight"],
        ["BBU1", "B2B UPS Dummy", "Freight"],
        ["CEVM", "CEVA Logistics - Miami", "Freight"],
        ["BBM1", "B2B US Mail Dummy", "Freight"],
        ["IDLM", "The Ideal Move LTD.", "Freight"],
        ["SCSD", "Supply Chain Solutions Overnight Durango", "Freight"],
        ["SCST", "Supply Chain Solutions Overnight Trinidad", "Freight"],
        ["SUSY", "Supreme Systems", "Freight"],
        ["EISN", "Express Installation Services LLC", "Freight"],
        ["WPHL", "Wayfair - Burlington", "Freight"],
        ["PWGL", "Pittsburgh White Glove, LLC", "Freight"],
        ["WCLT", "Wayfair - Charlotte", "Freight"],
        ["WLAX", "Wayfair - City of Industry", "Freight"],
        ["VDS1", "Updike Distribution - VDS", "Freight"],
        ["HUBG", "HUB Intermodal", "Freight"],
        ["UDCD", "Universal Logistics", "Freight"],
        ["CDNK", "Celadon", "Freight"],
        ["TFFM", "TForce Final Mile", "Freight"],
        ["RB77", "CH Robinson Canada", "Freight"],
        ["NAL2", "NAL - Linden 2 person teams", "Freight"],
        ["NAL3", "NAL - Linden 3 person teams", "Freight"],
        ["COLT", "Colt Express, LLC.", "Freight"],
        ["WRIC", "Wayfair - Chester", "Freight"],
        ["FM2P", "FastMile Linden 2 Person Teams", "Freight"],
        ["FM3P", "FastMile Linden 3 Person Teams", "Freight"],
        ["SRS2", "Ship Right - Concord", "Freight"],
        ["NAL99", "National American Logistics", "Freight"],
        ["SCWA", "Supply Chain Solutions Overnight - West Aspen", "Freight"],
        ["TDSF", "Tacoma Delivery Services", "Freight"],
        ["IEOA", "Interstate Overnight Aspen", "Freight"],
        ["TFOA", "TForce Overnight Aspen", "Freight"],
        ["WHFD", "Wayfair - Windsor", "Freight"],
        ["WMDT", "Wayfair - Lewisberry", "Freight"],
        ["WMSY", "Wayfair - Hammond", "Freight"],
        ["WBNA", "Wayfair - La Vergne", "Freight"],
        ["ADQT", "ADG Transport", "Freight"],
        ["EXPY", "Expressway", "Freight"],
        ["SNLP", "Schneider Port Logistics", "Freight"],
        ["SWIF", "Swift Intermodal", "Freight"],
        ["SCDS", "Schneider Intermodal", "Freight"],
        ["TFCH", "Traffic Tech", "Freight"],
        ["BLU2", "Blue Streak Couriers - JAX1", "Freight"],
        ["CBC2", "CBC Moving - Portland", "Freight"],
        ["MCBT", "McConnell Brothers Transfer & Storage", "Freight"],
        ["BFFR", "Buffalo Courier Services - ROCH", "Freight"],
        ["SHWP", "Shaw Hardwood", "Freight"],
        ["HTAM", "Highland Transport", "Freight"],
        ["CKRT", "Clarke Road", "Freight"],
        ["NALC", "North American Logistics Group - Canada", "Freight"],
        ["WYYZ", "Wayfair - Mississauga", "Freight"],
        ["MSLV", "Mesilla Valley Transportation", "Freight"],
        ["KRA1", "Kore Logistics - Alberta", "Freight"],
        ["FLXY", "Florida East Coast Railway", "Freight"],
        ["TQIN", "Forward Air", "Freight"],
        ["EXXA", "Exxact Express", "Freight"],
        ["SLOJ", "SalSon", "Freight"],
        ["AMJ8", "AMJ Campbell - Ottawa", "Freight"],
        ["AMJ9", "AMJ Campbell - London", "Freight"],
        ["AMJN", "AMJ Campbell - Sudbury/North Bay", "Freight"],
        ["SOPY", "Shaker Transport Inc", "Freight"],
        ["TCAM", "Transport America", "Freight"],
        ["MMQD", "Dicom M&M Transport", "Freight"],
        ["AMJ7", "AMJ Campbell - Moncton", "Freight"],
        ["HDSD", "Hackbarth Delivery Service", "Freight"],
        ["AMJW", "AMJ Campbell - Windsor", "Freight"],
        ["AMJK", "AMJ Campbell - Kingston", "Freight"],
        ["AMJF", "AMJ Campbell - Fredericton", "Freight"],
        ["AMJB", "AMJ Campbell - Brandon", "Freight"],
        ["AMJ0", "AMJ Campbell - Kamloops", "Freight"],
        ["AMJQ", "AMJ Campbell - Quebec City", "Freight"],
        ["AMJU", "AMJ Campbell - Newfoundland", "Freight"],
        ["AMJT", "AMJ Campbell - Thunder Bay", "Freight"],
        ["AMJS", "AMJ Campbell - Sydney", "Freight"],
        ["APDI", "Apogee", "Freight"],
        ["AMJG", "AMJ Campbell - Genelle", "Freight"],
        ["LNCM", "Lincoln Moving & Storage", "Freight"],
        ["EPML", "Epes Dedicated", "Freight"],
        ["ARLN", "Arlan RDS", "Freight"],
        ["ABT3", "A&B Rapid Trucking - Eureka", "Freight"],
        ["WAMJ", "AMJ - Wayfair Mississauga", "Freight"],
        ["PABV", "Pacific International Lines", "Freight"],
        ["BMAV", "Big M Transportation", "Freight"],
        ["CLIM", "Circle Logistics Inc.", "Freight"],
        ["CFGO", "Contrans", "Freight"],
        ["CRCR", "Crete Carrier Corp.", "Freight"],
        ["CSBI", "Crosby Trucking Service, Inc.", "Freight"],
        ["HRMN", "Hermann Transportation Services", "Freight"],
        ["HOLT", "Holland Transfer Company", "Freight"],
        ["PTES", "Pottle's Transportation", "Freight"],
        ["SRFI", "Southern Refrigerated Transport", "Freight"],
        ["CPQL", "Complete Logistics Company", "Freight"],
        ["WPDX", "Wayfair - Portland", "Freight"],
        ["SJYN", "SJY Transportation", "Freight"],
        ["HSD1", "HotShot Deliveries Inc - OMA", "Freight"],
        ["HSD2", "HotShot Deliveries Inc - DSM", "Freight"],
        ["HSD3", "HotShot Deliveries Inc - CID", "Freight"],
        ["UFLB", "Uber Freight", "Freight"],
        ["TLAY", "Timco Logistics", "Freight"],
        ["TOPH", "TopHAT Logistical Solutions", "Freight"],
        ["SMKV", "SSB Logistics", "Freight"],
        ["ESNL", "Estenson Logistics", "Freight"],
        ["CCNI", "Cardinal Logistics", "Freight"],
        ["W831", "Wayfair Delivers - Aurora", "Freight"],
        ["KNIM", "Knight IMDL", "Freight"],
        ["SPF1", "Super Friends Moving, LLC", "Freight"],
        ["WMSP", "Wayfair - New Brighton", "Freight"],
        ["WAUS", "Wayfair - Austin", "Freight"],
        ["WDRU", "Wayfair - Durham", "Freight"],
        ["WPHX", "Wayfair - Phoenix", "Freight"],
        ["WSEA", "Wayfair - Kent", "Freight"],
        ["WCMH", "Wayfair - Groveport", "Freight"],
        ["WSAT", "Wayfair - San Antonio", "Freight"],
        ["JWL3", "JW Logistics - Reno", "Freight"],
        ["EDGD", "Edge Transportation", "Freight"],
        ["TSGN", "Redwood Logistics", "Freight"],
        ["ATYL", "Atomic Transportation", "Freight"],
        ["CTDS", "Crosstown Delivery Service", "Freight"],
        ["TFXE", "Traffix Logistics", "Freight"],
        ["FLGI", "Flemings Transportation", "Freight"],
        ["JAKE", "A-A Logistics", "Freight"],
        ["AOPK", "Alsop Trucking", "Freight"],
        ["RTGA", "RT&T Logistics", "Freight"],
        ["COUR", "Coury Cartage", "Freight"],
        ["BTBJ", "BTS Transportation", "Freight"],
        ["FNTY", "Furniture Trans Systems", "Freight"],
        ["PWLO", "Power Logistics", "Freight"],
        ["DFFN", "DHL Freight Network", "Freight"],
        ["BJS20", "BJS (OLD-DO NOT USE)", "Freight"],
        ["RHE20", "Rhenus 2.0 - (Only Temporary / Testing Account)", "Freight"],
        ["ACLU", "ACL CARGO", "Freight"],
        ["MEDU", "MEDITERRANEAN SHIPPING COMPANY", "Freight"],
        ["ONEY", "OCEAN NETWORK EXPRESS PTE. LTD.", "Freight"],
        ["TRKU", "TURKON", "Freight"],
        ["YMLU", "YANG MING", "Freight"],
        ["SMD2", "Show Me Home Delivery - KC", "Freight"],
        ["xyz", "Hayward", "Freight"],
        ["BGVY", "Bogdan Delivery", "Freight"],
        ["JWL4", "JW Logistics - Seattle", "Freight"],
        ["LNRF", "Linn Star Transfer - Minot", "Freight"],
        ["USXI", "US Xpress", "Freight"],
        ["SS2P", "Supreme Systems Linden 2 person teams", "Freight"],
        ["SS3P", "Supreme Systems Linden 3 person teams", "Freight"],
        ["DTKO", "Durst Trucking", "Freight"],
        ["DPD20", "DPD 2.0", "Freight"],
        ["UKM20", "DHL Parcel UK 2.0", "Freight"],
        ["AMJZ", "AMJ Campbell - Halifax", "Freight"],
        ["JWL5", "JW Logistics - LAF", "Freight"],
        ["RAS3", "RAS Delivery Services - GRY", "Freight"],
        ["BLU3", "Blue Streak Couriers - JAX2", "Freight"],
        ["JWL6", "JW Logistics - Tulsa", "Freight"],
        ["JWL7", "JW Logstics - Shreveport", "Freight"],
        ["RHPLFN", "Rhenus Poland [FN]", "Freight"],
        ["USXD", "US Xpress Dedicated", "Freight"],
        ["CHD1", "Custom Delivery", "Freight"],
        ["BNMS", "BANNISTER MOVING & STORAGE INC", "Freight"],
        ["MMVB", "Merchants Moving and Storage", "Freight"],
        ["SBEX", "Silver Bullet Express", "Freight"],
        ["SVXL", "Superior Service Transport Inc", "Freight"],
        ["STA1", "Stay Alfred", "Freight"],
        ["CEVI", "CEVA Logistics - DO NOT USE", "Freight"],
        ["WMKE", "Wayfair - Oak Creek", "Freight"],
        ["W823", "Wayfair Delivers - Pompano Beach", "Freight"],
        ["KMBL", "Kimball", "Freight"],
        ["CVYI", "Convoy", "Freight"],
        ["UPDK", "Updike Distribution", "Freight"],
        ["RHUK", "Rhenus UK", "Freight"],
        ["LIT1", "Lithonia", "Freight"],
        ["EAT1", "Eaton", "Freight"],
        ["COLG", "Conner Logistics Inc", "Freight"],
        ["NWTW", "Brouwer - DO NOT USE", "Freight"],
        ["FIT0", "Final Touch", "Freight"],
        ["AODS", "Allroads", "Freight"],
        ["SEL1", "Select Express & Logistics 3P", "Freight"],
        ["PRCS", "Professional Cargo Services Inc", "Freight"],
        ["MHKC", "Mohawk Transportation of Georgia, LLC.", "Freight"],
        ["GBI1", "Global Industries Inc", "Freight"],
        ["TWY1", "Trendway", "Freight"],
        ["FLC1", "Fluid Concepts", "Freight"],
        ["SCS1", "Scandinavian Spaces", "Freight"],
        ["ADW1", "Andreu World", "Freight"],
        ["LGF1", "LogiFlex", "Freight"],
        ["SNT1", "Senator", "Freight"],
        ["HLC1", "Halcon", "Freight"],
        ["DEW1", "David Edward", "Freight"],
        ["VFF1", "Valley Forge Fabrics Inc", "Freight"],
        ["SHO1", "Shaw Hospitality", "Freight"],
        ["MHK1", "Mohawk Flooring", "Freight"],
        ["ARAB", "Action Courier", "Freight"],
        ["WLAS", "Wayfair - Las Vegas", "Freight"],
        ["W937", "Wayfair Delivers - Austin", "Freight"],
        ["W942", "Wayfair Delivers - San Antonio", "Freight"],
        ["GLSP", "GLS", "Freight"],
        ["CEMS", "Central Maine Moving & Storage", "Freight"],
        ["ECF1", "Edgecombe Furniture", "Freight"],
        ["WMCI", "Wayfair - Lenexa", "Freight"],
        ["AR2P", "Aria - 2 person teams", "Freight"],
        ["AR3P", "Aria - 3 person teams", "Freight"],
        ["SMD3", "Show Me Home - ABDA", "Freight"],
        ["PITK", "Pintos Trucking", "Freight"],
        ["WLUK", "Wayfair - West Chester", "Freight"],
        ["WSDF", "Wayfair - Louisville", "Freight"],
        ["WTX7", "Wayfair - Houston", "Freight"],
        ["CRPD", "CRST Dedicated", "Freight"],
        ["WPLG", "Western Peaks Logistics", "Freight"],
        ["EWDN", "EU Wayfair Delivery Network", "Freight"],
        ["W1004", "Wayfair Delivers - Houston", "Freight"],
        ["LSLY", "Linn Star Transfer - Wichita", "Freight"],
        ["3MOB", "3MNH - Outer Banks", "Freight"],
        ["CSPUK", "CitySprint UK LTD", "Freight"],
        ["ARNF", "Arnoff Moving and Storage Inc", "Freight"],
        ["WSTL", "Wayfair - Hazelwood", "Freight"],
        ["WPIT", "Wayfair - Oakdale", "Freight"],
        ["TTMD", "TTMS Dedicated", "Freight"],
        ["PAMD", "PAM Dedicated", "Freight"],
        ["GADD", "G&D Dedicated", "Freight"],
        ["RAS5", "RAS Delivery Services - ROA", "Freight"],
        ["CAAE", "Campbells Transport", "Freight"],
        ["CEMF", "CMS Logistics", "Freight"],
        ["HWDQ", "Hollywood Delivery Service", "Freight"],
        ["MTJG", "Moran", "Freight"],
        ["NDSS", "National Distribution Services", "Freight"],
        ["SOLG", "Need It Now Delivers", "Freight"],
        ["SAXN", "Star Delivery (210)", "Freight"],
        ["1FRO", "Freight Rite Inc", "Freight"],
        ["IEAW", "Interstate Express -Asp Winter", "Freight"],
        ["RDLK", "Road One East", "Freight"],
        ["NTRG", "NEXT", "Freight"],
        ["IMCL", "IMC", "Freight"],
        ["KNBK", "Knight Drayage Services", "Freight"],
        ["MTIP", "MTI", "Freight"],
        ["BNRP", "RBI", "Freight"],
        ["LGOA", "LOGISTICS ONE", "Freight"],
        ["MPLT", "PAUL MILLER TRUCKING", "Freight"],
        ["HMFR", "HIGHLIGHT MOTOR FREIGHT", "Freight"],
        ["KRSK", "KRISKA TRANSPORTATION", "Freight"],
        ["CMFH", "Challenger", "Freight"],
        ["TAMI", "TransAM", "Freight"],
        ["SMTA", "SMITH TRANSPORT", "Freight"],
        ["COZT", "COT Trucking", "Freight"],
        ["AMXK", "AM Trans", "Freight"],
        ["CTRQ", "CFI", "Freight"],
        ["RCXB", "Red Classic", "Freight"],
    ];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function getCarrierCode($code)
    {
        foreach ($this->carrierCodes as $carrier) {
            if (count($carrier) != 3 || $code != $carrier[0]) {
                continue;
            }

            return [
                'code' => $carrier[0],
                'name' => $carrier[1],
                'method' => $carrier[2],
                'isTruck' => ($carrier[2] == 'Freight')
            ];
        }

        return null;
    }

    private function getShippingChannel($carrierCode)
    {
        if ($carrierCode['code'] == 'FDEG') {
            $shippingChannelKey = BulkOutboundOrderDelivery::TYPE_SHIPPING_CHANNEL_FEDEX;
        } elseif ($carrierCode['code'] == 'UPSN') {
            $shippingChannelKey = BulkOutboundOrderDelivery::TYPE_SHIPPING_CHANNEL_UPS;
        } elseif ($carrierCode['isTruck']) {
            $shippingChannelKey = BulkOutboundOrderDelivery::TYPE_SHIPPING_CHANNEL_TRUCK;
        } else {
            throw new LogicException("unknown shipping carrier code...");
        }

        return $shippingChannelKey;
    }

    private function getCommodity($sku, $userId)
    {
        $commodity = BulkCommodity::where('SKU', $sku)
            ->withoutDisabled()
            ->where('user_id', $userId)
            ->first();

        if (!$commodity && str_contains($sku, '-')) {
            $skuList = explode('-', $sku);
            foreach ($skuList as $skuPart) {
                $commodity = BulkCommodity::where('SKU', $skuPart)
                    ->withoutDisabled()
                    ->where('user_id', $userId)
                    ->first();
                if ($commodity) break;
            }
        }

        if (!$commodity) {
            $commodity = BulkCommodity::where('platformSKU', 'like', '%' . $sku . '%')
                ->withoutDisabled()
                ->where('user_id', $userId)
                ->first();
        }

        return $commodity;
    }

    private function createDeliveryBox($delivery, $tracking, $labelUrl)
    {
        $newBox = new BulkOutboundOrderDeliveryBox();
        $newBox->type = 'box';
        $newBox->tracking_no = $tracking;
        $newBox->label_image_url = $labelUrl;

        $delivery->boxes()->save($newBox);

        return $newBox;
    }

    private function createDeliveryBoxItem($box, $commodityId, $count)
    {
        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodityId;
        $boxItem->count = $count;
        $box->items()->save($boxItem);

        return $boxItem;
    }

    private function splitDeliveryBoxItemsIntoBox($boxMap, $items)
    {
        $boxItemMap = [];
        // 上一轮最后摆放的box位置，起始值为0
        $endBoxIndex = 0;
        foreach ($items as $item) {
            $commodityId = $item['commodity_id'];
            $count = $item['count'];

            while (true) {
                // 上一轮摆放结束于最后一个box，重置开始位置
                if ($endBoxIndex > count($boxMap) - 1) {
                    $endBoxIndex = 0;
                }

                $boxIndex = 0;
                foreach ($boxMap as $tracking => $box) {
                    // 只有当前box索引位置大于等于上一轮最后结束的box位置，才开始本轮摆放
                    if ($boxIndex >= $endBoxIndex) {
                        if ($count <= 0) continue;
                        if (!isset($boxItemMap[$tracking][$commodityId])) {
                            $boxItemMap[$tracking][$commodityId] = 0;
                        }
                        $boxItemMap[$tracking][$commodityId] += 1;
                        $count -= 1;
                    }
                    $boxIndex += 1;
                }
                $endBoxIndex = $boxIndex;
                if ($count <= 0) break;
            }
        }
        return $boxItemMap;
    }

    private function createOrderMeta($order, $val, $boxMap, $boxItemMap, $accessData, $labelInfos, $carrierCode)
    {
        $parcels = [];

        foreach ($boxMap as $tracking => $box) {
            $items = $boxItemMap[$tracking];

            $parcel = [
                'package' => [
                    'code' => [
                        'type' => 'TRACKING_NUMBER',
                        'value' => $tracking,
                    ],
                    'weight' => $box->calculateBoxTotalWeight(),
                ],
                'items' => [],
            ];

            foreach ($items as $commodityId => $count) {
                $commodity = BulkCommodity::find($commodityId);
                $parcel['items'][] = [
                    'partNumber' => $commodity->SKU,
                    'quantity' => $count,
                ];
            }

            $parcels[] = $parcel;
        }


        $orderMeta = [
            'poNumber' => $val['poNumber'],
            'supplierId' => $accessData['supplier_id'],
            'packageCount' => $labelInfos[0]['numberOfLabels'],
            'weight' => $order->calculateTotalWeight(),
            'volume' => $order->calculateTotalVolume(),
            'carrierCode' => $carrierCode['code'],
            'shipSpeed' => $val['shippingInfo']['shipSpeed'],
            'trackingNumber' => $labelInfos[0]['trackingNumber'],
            'shipDate' => Carbon::now(),
            'sourceAddress' => $val['warehouse'],
            'destinationAddress' => $val['shipTo'],
            'smallParcelShipments' => $parcels,
        ];
        $order->sales_order_meta = json_encode($orderMeta);
        $order->save();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $boxMap = ['tracking1' => [], 'tracking2' => []];
        $items = [
            ['commodity_id' => 1, 'count' => 1],
            ['commodity_id' => 2, 'count' => 1],
        ];
        $this->splitDeliveryBoxItemsIntoBox($boxMap, $items);
        exit();

        Helper::WriteLog('zipto_sales', '[Wayfair] Sync Orders Service Start...');

        $users = config('services.wayfair');

        foreach ($users as $userId => $accessData) {
            $service = new WayfairService($accessData['client_id'], $accessData['client_secret']);
            // $res = $service->getOrders($this->option('limit'));

            // if (!$res || !isset($res['data']['getDropshipPurchaseOrders'])) {
            //     break;
            // }

            // $orders = $res['data']['getDropshipPurchaseOrders'];

            $orders = [json_decode('{"poNumber":"CS277808388","poDate":"2020-10-13 15:49:29.000000 +00:00","estimatedShipDate":"2020-10-15 00:00:00.000000 +00:00","customerName":"Chris Gleason","customerAddress1":"16 Purvis Street","customerAddress2":"","customerCity":"Watertown","customerState":"MA","customerPostalCode":"02472-1758","orderType":null,"shippingInfo":{"shipSpeed":"GROUND","carrierCode":"UPSN"},"packingSlipUrl":"https://api.wayfair.com/v1/packing_slip/CS277808388","warehouse":{"id":"69248","name":"Eisho Co., LTD CA 92337","address":{"name":"Eisho Co., LTD CA 92337","address1":"10727 Commerce Way","address2":"unit a","address3":null,"city":"Fontana","state":"CA","country":"USA","postalCode":"92337"}},"products":[{"partNumber":"EISWAU0007W1","quantity":"1","price":26,"event":null},{"partNumber":"SW0010CMGY4Q3-WF","quantity":"1","price":20,"event":null}],"shipTo":{"name":"Chris Gleason","address1":"16 Purvis Street","address2":"","address3":null,"city":"Watertown","state":"MA","country":"US","postalCode":"02472-1758","phoneNumber":"31525090652"}}')];

            foreach ($orders as $val) {
                try {
                    Helper::WriteLog('zipto_sales', '[Wayfair] Sync Orders Service ' . $val['poNumber'] . ' Start...');

                    $bulkOrder = BulkOutboundOrder::where('sales_name', User::SALES_WAYFAIR)
                        ->where('sales_order_id', $val['poNumber'])
                        ->where('user_id', $userId)
                        ->first();

                    // 是否已经存在order
                    if ($bulkOrder) {
                        if ($bulkOrder->state == BulkOutboundOrder::STATE_DRAFT) {
                            Helper::WriteLog('zipto_sales', $val['poNumber'] . " confirm...");
                            $bulkOrder->runEvent('confirm_order');
                        }
                        continue;
                    }

                    $carrierInfo = $val['shippingInfo']['carrierCode'];
                    $carrierCode = $this->getCarrierCode($carrierInfo);

                    if (!$carrierCode) {
                        throw new LogicException($val['poNumber'] . " unknown shipping carrier code...");
                    }

                    // 订单所属仓库
                    $warehouse = Warehouse::query()
                        ->where('postal_code', $val['warehouse']['address']['postalCode'])
                        ->where('street1', $val['warehouse']['address']['address1'])
                        ->first();

                    if (!$warehouse) {
                        throw new LogicException($val['poNumber'] . " unknown warehouse...");
                    }

                    // 判断sku是否存在
                    $orderItems = $val['products'];
                    $items = [];
                    $uniqSKUs = [];
                    foreach ($orderItems as $orderItem) {
                        $sku = $orderItem['partNumber'];
                        $commodity = $this->getCommodity($sku, $userId);

                        if ($commodity) {
                            if (!isset($items[$commodity->id])) {
                                $items[$commodity->id] = ['count' => 0];
                            }
                            $items[$commodity->id]['commodity_id'] = $commodity->id;
                            $items[$commodity->id]['count'] += $orderItem['quantity'];
                        }

                        $uniqSKUs[] = $sku;
                    }

                    // 订单内的sku与系统完全匹配
                    $uniqSKUCount = count(array_unique($uniqSKUs));
                    $itemsCount = count($items);
                    if ($itemsCount != $uniqSKUCount || $itemsCount == 0 || $uniqSKUCount == 0) {
                        throw new LogicException($val['poNumber'] . "Wayfair items count " . $uniqSKUCount . " Not equal to Zipto items count" . count($items));
                    }

                    $acceptItems = [];
                    foreach ($orderItems as $item) {
                        $acceptItem = [];
                        $acceptItem['partNumber'] = $item['partNumber'];
                        $acceptItem['quantity'] = $item['quantity'];
                        $acceptItem['unitPrice'] = $item['price'];
                        $acceptItem['estimatedShipDate'] = Carbon::now();
                        $acceptItems[] = $acceptItem;
                    }

                    $accept = $service->acceptOrder($val['poNumber'], $val['shippingInfo']['shipSpeed'], $acceptItems);
                    if (!isset($accept['data']['purchaseOrders']['accept']['id'])) {
                        throw new LogicException($val['poNumber'] . " accept failed..." . json_encode($accept));
                    }

                    // 获取Label
                    $labelResponse = $service->getLabel($val['poNumber'], $val['warehouse']['id'], $carrierCode['isTruck']);
                    Helper::WriteLog('zipto_sales', "[Wayfair] Get Label: " . $val['poNumber'] . " " . json_encode($labelResponse));
                    if (empty($labelResponse['labelUrl']) || empty($labelResponse['packingSlipUrl']) || !isset($labelResponse['data']['labelGenerationEvents'][0]['generatedShippingLabels'][0]['trackingNumber'])) {
                        throw new LogicException($val['poNumber'] . " get label failed..." . json_encode($labelResponse));
                    }

                    // 每个货物的数量都必须大于0
                    $itemsCount = collect($items)->every(function ($value, $key) {
                        return is_numeric($value['count']) && $value['count'] > 0;
                    });

                    if (count($items) == 0 || !$itemsCount) {
                        continue;
                    }

                    \DB::transaction(function () use ($userId, $accessData, $carrierCode, $items, $warehouse, $val, $labelResponse) {
                        $labelUrl = $labelResponse['labelUrl'];
                        $packingSlipUrl = $labelResponse['packingSlipUrl'];
                        $labelInfos = $labelResponse['data']['labelGenerationEvents'][0]['generatedShippingLabels'];

                        // 开始创建订单
                        $order = new BulkOutboundOrder();
                        $order->user_id = $userId;
                        $order->warehouse_id = isset($warehouse->id) ? $warehouse->id : 1;
                        $order->type = BulkOutboundOrder::TYPE_WAYFAIR;
                        $order->sales_name = User::SALES_WAYFAIR;
                        $order->sales_order_id = $val['poNumber'];
                        $order->save();

                        if (empty($val['shipTo']['postalCode']) || empty($val['shipTo']['country'])) {
                            throw new LogicException($val['poNumber'] . "Wayfair postal_code or country is null.");
                        }

                        // 发货信息
                        $delivery = new BulkOutboundOrderDelivery([
                            'shipping_channel_key' => $this->getShippingChannel($carrierCode),
                            'packing_slip_url' => $packingSlipUrl,
                        ]);
                        $order->deliveries()->save($delivery);

                        $deliveryAddress = new OrderAddress([
                            'contact_name' => $val['shipTo']['name'],
                            'company_name' => $val['shipTo']['name'],
                            'phone' => $val['shipTo']['phoneNumber'],
                            'country' => $val['shipTo']['country'],
                            'state' => $val['shipTo']['state'],
                            'city' => $val['shipTo']['city'],
                            'street1' => $val['shipTo']['address1'],
                            'street2' => $val['shipTo']['address2'],
                            'street3' => $val['shipTo']['address3'],
                            'postal_code' => $val['shipTo']['postalCode'],
                        ]);
                        $delivery->shipTo()->save($deliveryAddress);

                        // 发货信息中包含的货物
                        foreach ($items as $item) {
                            $deliveryItem = new BulkOutboundOrderDeliveryItem([
                                'commodity_id' => $item['commodity_id'],
                                'count' => $item['count']
                            ]);
                            $delivery->items()->save($deliveryItem);
                        }

                        $boxMap = [];
                        $boxItemMap = [];

                        // 发货信息分箱
                        if ($carrierCode['isTruck']) {
                            // 卡车发货 只有一个箱子
                            if ($labelInfos[0]['numberOfLabels'] != 1) {
                                throw new LogicException($val['poNumber'] . "numberOfLabels greater than 1 and shipping channel is Truck.");
                            }

                            $newBox = $this->createDeliveryBox($delivery, $labelInfos[0]['trackingNumber'], $labelUrl);
                            $boxMap[$labelInfos[0]['trackingNumber']] = $newBox;

                            foreach ($items as $item) {
                                $this->createDeliveryBoxItem($newBox, $item['commodity_id'], $item['count']);
                            }
                        } else {
                            // 非卡车发货 有多少个label就有多少个箱子
                            // 每个产品每箱挨个放1个，循环放，直到放完
                            $trackings = explode(',', $labelInfos[0]['trackingNumber']);
                            foreach ($trackings as $tracking) {
                                $newBox = $this->createDeliveryBox($delivery, $tracking, $labelUrl);
                                $boxMap[$tracking] = $newBox;
                                $boxItemMap[$tracking] = [];
                            }

                            $boxItemMap = $this->splitDeliveryBoxItemsIntoBox($boxMap, $items);

                            foreach ($boxItemMap as $tracking => $itemInfo) {
                                foreach ($itemInfo as $commodityId => $count) {
                                    $this->createDeliveryBoxItem($boxMap[$tracking], $commodityId, $count);
                                }
                            }
                        }

                        $this->createOrderMeta($order, $val, $boxMap, $boxItemMap, $accessData, $labelInfos, $carrierCode);

                        $order->runEvent('confirm_order');
                    });
                } catch (\Exception $e) {
                    Helper::WriteLog('zipto_sales', "[Wayfair] " . $val['poNumber'] . " " . $e->getMessage() . " " . $e->getTraceAsString() . " " . json_encode($val));
                }

                if ($this->option('once') != 0) {
                    break;
                }
            }
        }

        Helper::WriteLog('zipto_sales', '[Wayfair] Sync Orders Service End...');
    }
}
