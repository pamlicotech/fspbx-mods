local json = require "resources.functions.lunajson"
local unix = require "socket.unix"

local sounds =
    "/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app/"

local recording_dir = "/tmp/fspbx-mobile-app/"
local socket_path = "/run/fspbx-mobile-app/backend.sock"

local function get(name)
    return session:getVariable(name) or ""
end

local function valid_uuid(value)
    return #value == 36 and value:match(
        "^%x%x%x%x%x%x%x%x%-%x%x%x%x%-%x%x%x%x%-%x%x%x%x%-%x%x%x%x%x%x%x%x%x%x%x%x$"
    )
end

local function valid_extension(value)
    return #value <= 12 and value:match("^%d+$")
end

local function play(name)
    if session:ready() then
        session:streamFile(sounds .. name .. ".wav")
    end
end

local function finish(name)
    if session:ready() then
        if name then play(name) end
        session:hangup("NORMAL_CLEARING")
    end
end

local function digits(prompt, minimum, maximum, pattern)
    if not session:ready() then return "" end

    return session:playAndGetDigits(
        minimum,
        maximum,
        1,
        8000,
        "#",
        sounds .. prompt .. ".wav",
        sounds .. "invalid_selection.wav",
        pattern
    ) or ""
end

local domain = get("domain_uuid")
local domain_name = get("domain_name")
local caller_uuid = get("extension_uuid")
local caller = get("sip_auth_username")
local realm = get("sip_auth_realm")
local destination = get("destination_number")
local call_uuid = get("uuid")

-- Feature code supplied by the installed dialplan.
-- Retain compatibility with older *66 installations.
local feature_code = (argv and argv[1]) or "*66"

local target = nil

if feature_code:match("^%*%d%d%d?%d?$") then
    if destination:sub(1, #feature_code) == feature_code then
        local suffix = destination:sub(#feature_code + 1)

        if suffix:match("^%d*$") and #suffix <= 12 then
            target = suffix
        end
    end
end

if not session:ready() then return end

-- Protect authorization PINs from DTMF logging.
session:setVariable("sensitive_dtmf", "true")

session:answer()

if get("sip_authorized") ~= "true"
    or not valid_uuid(domain)
    or not valid_uuid(caller_uuid)
    or not valid_uuid(call_uuid)
    or target == nil then

    finish("access_denied")
    return
end

local missing_sip_identity = caller == "" and realm == ""
if missing_sip_identity then
    caller = get("sip_from_user")
end

if not valid_extension(caller)
    or (not missing_sip_identity and (realm == "" or realm:lower() ~= domain_name:lower())) then

    finish("access_denied")
    return
end

if target == "" then target = caller end

if not valid_extension(target) then
    finish("invalid_extension")
    return
end

local function backend(action, input)
    local client

    local ok, result = pcall(function()

        if type(unix) == "table" then
            client = assert(unix.stream())
        else
            client = assert(unix())
        end

        client:settimeout(100)
        assert(client:connect(socket_path))

        local request = json.encode({
            action = action,
            domain = domain,
            caller = caller,
            target = target,
            input = input or ""
        })

        assert(client:send(request .. "\n"))

        local response = assert(client:receive("*l"))

        return json.decode(response)
    end)

    if client then client:close() end

    if ok and type(result) == "table" then
        return result
    end

    return {status = "internal_error"}
end

local result = backend("status")

if result.status == "extension_not_found" then
    finish(missing_sip_identity and "access_denied" or "invalid_extension")
    return
end

if result.status == "access_denied"
    or result.status == "extension_suspended" then
    finish("access_denied")
    return
end

if result.status == "internal_error" then
    finish("service_error")
    return
end

if result.caller_uuid ~= caller_uuid
    or result.domain_name ~= domain_name then

    finish("access_denied")
    return
end

if missing_sip_identity and result.allow_missing_sip_identity ~= true then
    finish("access_denied")
    return
end

if not result.menu_enabled then
    finish("disabled")
    return
end

local function reset_password()
    if digits("reset_menu", 1, 1, "[12]") ~= "1" then
        finish()
        return
    end

    play("reset_warning")

    local attempts = tonumber(result.pin_attempts) or 3
    attempts = math.max(1, math.min(3, attempts))

    for attempt = 1, attempts do

        local pin = digits(
            "enter_pin",
            6,
            20,
            "^[0-9]{6,20}$"
        )

        if pin == "" or not session:ready() then
            finish()
            return
        end

        local response = backend("reset", pin)

        pin = nil

        if response.status == "reset_success" then
            finish("reset_success")
            return

        elseif response.status == "invalid_pin" then
            play("invalid_pin")

        elseif response.status == "rate_limited" then
            finish("access_denied")
            return

        elseif missing_sip_identity then
            finish("access_denied")
            return

        elseif response.status == "reset_disabled" then
            finish("reset_disabled")
            return

        elseif response.status == "no_email" then
            finish("no_email")
            return

        else
            finish("service_error")
            return
        end
    end

    finish("access_denied")
    return
end

play("welcome")

local support_request_only = missing_sip_identity
    and result.status == "not_subscribed"

if missing_sip_identity and not support_request_only then
    if result.status ~= "active" then
        finish(result.status == "inactive" and "inactive" or "service_error")
        return
    end

    if not result.reset_enabled then
        finish("reset_disabled")
        return
    end

    return reset_password()
end

-- ACTIVE SUBSCRIPTION
if result.status == "active" then

    if caller == target then
        play("active")
    else
        play("active_other")
    end


    if not result.reset_enabled then
        finish("reset_disabled")
        return
    end

    if not result.email_configured then
        finish("no_email")
        return
    end

    return reset_password()
end

-- INACTIVE SUBSCRIPTION
if result.status == "inactive" then
    finish("inactive")
    return
end

-- NEW SUBSCRIPTION REQUEST
if result.status ~= "not_subscribed" then
    finish("service_error")
    return
end

if caller == target then
    play("no_subscription")
else
    play("no_subscription_other")
end

if not result.request_enabled then
    finish("request_disabled")
    return
end

if digits("request_menu", 1, 1, "[12]") ~= "1" then
    finish()
    return
end

play("billing_warning")

-- Announce configured monthly price, when valid.
local price = tonumber(result.monthly_price)

if not price or price < 0 or price > 10000 then
    finish("service_error")
    return
end

local disclosed_price = string.format("%.2f", price)
local price_audio = freeswitch.API():execute(
    "say_string",
    "en en CURRENCY PRONOUNCED " .. disclosed_price
)

if type(price_audio) ~= "string" or not price_audio:match("^file_string://.+") then
    finish("service_error")
    return
end

session:streamFile(price_audio)

if digits("billing_confirm", 1, 1, "[12]") ~= "1" then
    finish()
    return
end

local prepared = backend(
    "request",
    (support_request_only and "prepare-support:" or "prepare:")
        .. disclosed_price
)

if prepared.status ~= "prepared"
    or type(prepared.recording_id) ~= "string"
    or not valid_uuid(prepared.recording_id) then
    finish("service_error")
    return
end

local recording_id = prepared.recording_id
local recording = recording_dir .. recording_id .. ".wav"

local seconds = tonumber(result.record_seconds) or 30
seconds = math.max(5, math.min(30, seconds))

function mobile_record_callback(s, input_type, obj, arg)
    if input_type == "dtmf" and obj.digit == "#" then
        return "break"
    end

    return "true"
end

for attempt = 1, 3 do

    if not session:ready() then break end

    os.remove(recording)

    play("record_authorization")

    session:execute(
        "playback",
        "tone_stream://%(250,0,1000)"
    )

    session:setInputCallback(
        "mobile_record_callback", ""
    )

    local recorded = pcall(function()
        session:recordFile(
            recording,
            seconds,
            0,
            0
        )
    end)

    session:unsetInputCallback()

    if not session:ready() then break end

    local file = io.open(recording, "rb")
    local size = 0

    if file then
        size = file:seek("end") or 0
        file:close()
    end

    if not recorded or size < 16000 then

        play("recording_invalid")

    else

        if result.record_playback then
            play("playback")
            session:streamFile(recording)
        end

        local selection = digits(
            "record_confirm", 1, 1, "[123]"
        )

        if selection == "1" and session:ready() then

            local response = backend(
                "request",
                recording_id
            )

            os.remove(recording)

            if response.status == "request_success" then
                finish("request_success")

            elseif response.status == "duplicate_request" then
                finish("duplicate_request")

            elseif response.status == "request_disabled" then
                finish("request_disabled")

            else
                finish("service_error")
            end

            return

        elseif selection ~= "2" then

            os.remove(recording)
            finish()
            return
        end
    end
end

os.remove(recording)
finish()
