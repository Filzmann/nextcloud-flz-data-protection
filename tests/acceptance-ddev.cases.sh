# Automatisierte DDEV-Abnahme der Faelle aus docs/manual-acceptance.md (flz_data_protection)
# handle_case <ID> <DOC> <ADMIN_JAR> <USER_JAR>  ->  0 automatisiert, 2 manuell
handle_case() {
    local id="$1" doc="$2" admin_jar="$3" user_jar="$4"
    case "$id" in
        R1)
            acc_expect_contains "$id" "$user_jar" GET '/apps/flz_data_protection/' '' 200 'apps/flz_data_protection'
            return 0 ;;
    esac
    if acc_generic_case "flz_data_protection" "$id" "$doc" "$admin_jar" "$user_jar"; then return 0; fi
    ACC_MANUAL_REASON='fachlicher UI-/API-Flow – manuell abzunehmen'
    return 2
}
