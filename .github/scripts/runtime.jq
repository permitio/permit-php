# Lock the lower bound of each published caret range. Let Composer resolve transitives.
if $resolution == "lowest" then
  .require |= with_entries(
    if .key | contains("/") then
      if .value | test("^\\^[0-9]+\\.[0-9]+(\\.[0-9]+)?$") then
        .value |= ltrimstr("^")
      else
        error("Review the runtime floor for " + .key)
      end
    else . end)
elif $resolution == "highest" then .
else error("Unknown dependency resolution") end
