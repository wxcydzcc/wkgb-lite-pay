# Contributing / 参与贡献

Contributions are welcome through GitHub issues and pull requests.

1. Fork the repository and create a focused branch.
2. Keep changes compatible with WordPress 6.8+ and PHP 8.0+.
3. Preserve nonce, authorization, signature, amount, transaction, and idempotency checks.
4. Run `php -l` on every PHP file and `msgfmt --check-format` on translation files.
5. Never commit merchant keys, tokens, production database exports, customer data, or private logs.
6. Explain payment-flow or database changes clearly in the pull request.

欢迎通过 Issue 和 Pull Request 参与：

1. Fork 仓库并为单一改动创建分支。
2. 保持兼容 WordPress 6.8+ 和 PHP 8.0+。
3. 不得削弱 Nonce、权限、签名、金额、事务和幂等校验。
4. 提交前检查全部 PHP 文件和语言文件。
5. 禁止提交商户密钥、令牌、正式数据库、用户隐私或私人日志。
6. 涉及支付流程和数据库时，请在 Pull Request 中说明影响和验证方式。
