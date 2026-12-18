# Uniflow identity after the commerce split

The Darkwood callback uses the verified subject against uniflow_user.darkwood_uid. Keep the existing pilot restrictions. Email alone never links a local account. A fresh registration cannot claim an existing canonical address. Disabled users cannot start a session. Email verification requires matching verified claims. The separate explicit provider/subject links are stored in uniflow_user_oauth. They never substitute for the Darkwood UID.

Keep the historical JWT audience and principal label for the Programs API. Both must match before user resolution. Retire active web sessions before upgrading the serialized user class.
