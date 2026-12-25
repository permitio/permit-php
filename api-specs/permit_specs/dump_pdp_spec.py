"""Print the OpenAPI document of the PDP image this runs in, without a key or a network."""

import json

# These are in the image, and not in this repository.
from horizon import pdp  # ty: ignore[unresolved-import]
from horizon.startup import api_keys  # ty: ignore[unresolved-import]
from horizon.startup.schemas import RemoteConfig  # ty: ignore[unresolved-import]

# The PDP reads its key and configuration from the Permit API at start-up. Neither changes the spec.
api_keys._env_api_key = "offline"
pdp.hand_off_env_api_key = lambda: None
pdp.get_remote_config = lambda: RemoteConfig()
print("SPEC:" + json.dumps(pdp.PermitPDP()._app.openapi()))
