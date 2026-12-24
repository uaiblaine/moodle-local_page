# legacy_gone_context: a page whose context is gone throws instead of answering as a missing one.
s{catch \(\\dml_missing_record_exception \$exception\)}{catch (\\dml_transaction_exception \$exception)};
